<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Exceptions\ApiException;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\AuthService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\View\View;

class WebsiteGoogleAuthController extends Controller
{
    public function start(Request $request, string $intent): RedirectResponse
    {
        $next = $request->query('next');
        $flow = [
            'intent' => $intent,
            'surface' => $request->query('surface') === 'laravel' ? 'laravel' : 'website',
            'next' => is_string($next) && preg_match('~^/(?!/)[^\\\\\\x00-\\x20\\x7f]*$~D', $next) && strlen($next) <= 1500
                ? $next : '/dashboard/',
            'state' => Str::random(48),
            'verifier' => Str::random(64),
            'expires' => now()->addMinutes(10)->timestamp,
        ];

        $request->session()->forget(['google_oauth', 'google_link', 'google_session']);
        if (! $this->configured()) {
            return $this->failure($flow, 'unavailable');
        }

        $request->session()->put('google_oauth', $flow);
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $flow['verifier'], true)), '+/', '-_'), '=');

        return redirect()->away('https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query([
            'client_id' => config('services.google.client_id'),
            'redirect_uri' => config('services.google.redirect'),
            'response_type' => 'code',
            'scope' => 'openid email profile',
            'state' => $flow['state'],
            'code_challenge' => $challenge,
            'code_challenge_method' => 'S256',
            'prompt' => 'select_account',
        ], '', '&', PHP_QUERY_RFC3986))->header('Referrer-Policy', 'no-referrer');
    }

    public function callback(Request $request, AuthService $auth): RedirectResponse
    {
        $flow = $request->session()->pull('google_oauth');
        $state = $request->query('state');
        $code = $request->query('code');
        if (! $this->current($flow) || ! is_string($state) || ! hash_equals($flow['state'], $state)) {
            return $this->failure([], 'expired');
        }
        if (! is_string($code) || $code === '' || ! $this->configured()) {
            return $this->failure($flow, 'cancelled');
        }

        try {
            $token = Http::asForm()->acceptJson()->withoutRedirecting()->timeout(12)
                ->post('https://oauth2.googleapis.com/token', [
                    'grant_type' => 'authorization_code',
                    'code' => $code,
                    'client_id' => config('services.google.client_id'),
                    'client_secret' => config('services.google.client_secret'),
                    'redirect_uri' => config('services.google.redirect'),
                    'code_verifier' => $flow['verifier'],
                ]);
            $accessToken = $token->successful() ? $token->json('access_token') : null;
            if (! is_string($accessToken) || $accessToken === '') {
                return $this->failure($flow, 'failed');
            }
            $response = Http::withToken($accessToken)->acceptJson()->withoutRedirecting()->timeout(12)
                ->get('https://openidconnect.googleapis.com/v1/userinfo');
        } catch (ConnectionException) {
            return $this->failure($flow, 'failed');
        }

        $subject = $response->json('sub');
        $email = $response->json('email');
        if (! $response->successful() || $response->json('email_verified') !== true
            || ! is_string($subject) || $subject === '' || strlen($subject) > 255
            || ! is_string($email) || strlen($email) > 190 || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return $this->failure($flow, 'failed');
        }
        $email = strtolower($email);
        $user = User::query()->where('google_subject', $subject)->first();
        if ($user !== null) {
            return $this->eligible($user) ? $this->complete($request, $user, $flow) : $this->failure($flow, 'failed');
        }

        $existing = User::query()->whereRaw('lower(email) = ?', [$email])->limit(2)->get();
        if ($existing->isNotEmpty()) {
            $user = $existing->first();
            if ($existing->count() !== 1 || ! $this->eligible($user) || $user->google_subject !== null) {
                return $this->failure($flow, 'failed');
            }
            $request->session()->put('google_link', [
                ...$flow, 'user' => $user->id, 'subject' => $subject, 'email' => $email,
            ]);

            return redirect()->route('website.google.confirm');
        }
        if ($flow['intent'] !== 'signup') {
            return $this->failure($flow, 'signup');
        }

        $name = $response->json('name');
        try {
            $user = DB::transaction(function () use ($auth, $name, $email, $subject, $response): User {
                $user = $auth->registerCustomer([
                    'name' => is_string($name) && trim($name) !== '' ? Str::substr(trim($name), 0, 150) : 'LawQik customer',
                    'email' => $email,
                    'password' => Str::random(64),
                ], issueToken: false)['user'];
                $user->forceFill([
                    'google_subject' => $subject,
                    'email_verified_at' => str_ends_with($email, '@gmail.com') || filled($response->json('hd')) ? now() : null,
                ])->save();

                return $user;
            });
        } catch (UniqueConstraintViolationException) {
            return $this->failure($flow, 'failed');
        }

        return $this->complete($request, $user, $flow);
    }

    public function confirm(Request $request): View|RedirectResponse
    {
        $link = $request->session()->get('google_link');

        return $this->current($link)
            ? view('website-auth', ['screen' => 'google-link', 'googleEmail' => $link['email']])
            : $this->failure([], 'expired');
    }

    public function link(Request $request, AuthService $auth): RedirectResponse
    {
        $link = $request->session()->get('google_link');
        if (! $this->current($link)) {
            return $this->failure([], 'expired');
        }
        $password = $request->validate(['password' => ['required', 'string', 'max:255']])['password'];
        try {
            $user = $auth->authenticate(['identifier' => $link['email'], 'password' => $password], 'customer');
        } catch (ApiException) {
            return back()->withErrors(['password' => 'Could not verify your LawQik password. Check it or try again later.']);
        }

        if (! $this->eligible($user) || $user->id !== $link['user']) {
            return $this->failure($link, 'failed');
        }
        try {
            $updated = User::query()->whereKey($user->id)->whereNull('google_subject')
                ->whereRaw('lower(email) = ?', [$link['email']])->update(['google_subject' => $link['subject']]);
        } catch (UniqueConstraintViolationException) {
            $updated = 0;
        }
        $request->session()->forget('google_link');

        return $updated === 1 ? $this->complete($request, $user, $link) : $this->failure($link, 'failed');
    }

    public function session(Request $request): JsonResponse
    {
        abort_unless($request->ajax(), 404);
        $handoff = $request->session()->pull('google_session');
        $user = $this->current($handoff) ? User::find($handoff['user']) : null;
        if (! $this->eligible($user)) {
            return response()->json(['message' => 'Your Google sign-in expired. Please try again.'], 401)
                ->header('Cache-Control', 'no-store');
        }

        return response()->json([
            'token' => $user->createToken('website-google', ['customer'])->plainTextToken,
            'user' => new UserResource($user->load('roles')),
            'next' => $handoff['next'],
        ])->header('Cache-Control', 'no-store');
    }

    private function complete(Request $request, User $user, array $flow): RedirectResponse
    {
        $user->forceFill(['last_login_at' => now()])->save();
        $request->session()->regenerate(true);
        if ($flow['surface'] === 'laravel') {
            Auth::guard('customer-web')->login($user);

            return redirect()->route('website.account');
        }
        $request->session()->put('google_session', [
            'user' => $user->id,
            'next' => $flow['next'],
            'expires' => now()->addMinute()->timestamp,
        ]);

        return redirect('/login/?google=complete')->header('Referrer-Policy', 'no-referrer');
    }

    private function failure(array $flow, string $reason): RedirectResponse
    {
        $signup = ($flow['intent'] ?? '') === 'signup';
        if (($flow['surface'] ?? '') === 'laravel') {
            return redirect()->route($signup ? 'website.customer.register' : 'website.customer.login')
                ->withErrors(['google' => 'Google sign-in could not be completed. Please try again.']);
        }

        return redirect(($signup ? '/register/' : '/login/').'?'.http_build_query([
            'google' => $reason,
            'next' => $flow['next'] ?? '/dashboard/',
        ]));
    }

    private function current(mixed $flow): bool
    {
        return is_array($flow) && ($flow['expires'] ?? 0) >= now()->timestamp;
    }

    private function eligible(?User $user): bool
    {
        return $user !== null && $user->account_type === 'customer' && $user->status === 'active'
            && ! $user->locked_until?->isFuture() && $user->hasRole('customer');
    }

    private function configured(): bool
    {
        return filled(config('services.google.client_id'))
            && filled(config('services.google.client_secret'))
            && filled(config('services.google.redirect'));
    }
}
