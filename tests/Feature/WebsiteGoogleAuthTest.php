<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WebsiteGoogleAuthTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        config(['services.google' => [
            'client_id' => 'test-client',
            'client_secret' => 'test-secret',
            'redirect' => 'https://lawqik.example/customer/google/callback',
        ]]);
        Http::preventStrayRequests();
    }

    public function test_google_signup_and_login_use_a_single_use_website_session(): void
    {
        $this->fakeGoogle();
        $state = $this->startGoogle('signup', '/checkout/?service=review');

        $this->get(route('website.google.callback', ['state' => $state, 'code' => 'test-code']))
            ->assertRedirect('/login/?google=complete');
        $customer = User::where('email', 'google-customer@gmail.com')->firstOrFail();
        $this->assertSame('google-subject-1', $customer->google_subject);
        $this->assertTrue($customer->hasRole('customer'));
        $this->assertNotNull($customer->customerProfile);
        $this->get(route('website.google.session'))->assertNotFound();
        $headers = ['X-Requested-With' => 'XMLHttpRequest'];
        $this->getJson(route('website.google.session'), $headers)
            ->assertOk()->assertJsonPath('next', '/checkout/?service=review')
            ->assertJsonPath('user.public_id', $customer->public_id)->assertJsonStructure(['token']);
        $this->getJson(route('website.google.session'), $headers)->assertUnauthorized();

        $state = $this->startGoogle('login', '/\\example.com');
        $this->get(route('website.google.callback', ['state' => $state, 'code' => 'test-code']))
            ->assertRedirect('/login/?google=complete');
        $this->getJson(route('website.google.session'), $headers)->assertJsonPath('next', '/dashboard/');
        $this->assertSame(1, User::where('google_subject', 'google-subject-1')->count());
    }

    public function test_an_existing_customer_must_confirm_their_password_before_linking(): void
    {
        $customer = $this->userWithRoles(['customer'], [
            'account_type' => 'customer',
            'email' => 'google-customer@gmail.com',
            'password' => 'lawqik-test-password',
        ]);
        $this->fakeGoogle();
        $state = $this->startGoogle('login');
        $this->get(route('website.google.callback', ['state' => $state, 'code' => 'test-code']))
            ->assertRedirect(route('website.google.confirm'));
        $this->get(route('website.google.confirm'))->assertSee('Connect Google and sign in');
        $this->post(route('website.google.link'), ['password' => 'incorrect'])->assertSessionHasErrors('password');
        $this->assertNull($customer->fresh()->google_subject);
        $this->post(route('website.google.link'), ['password' => 'lawqik-test-password'])
            ->assertRedirect('/login/?google=complete');
        $this->assertSame('google-subject-1', $customer->fresh()->google_subject);
    }

    public function test_invalid_state_is_rejected_before_google_is_called(): void
    {
        $this->startGoogle('signup');
        $this->get(route('website.google.callback', ['state' => 'invalid', 'code' => 'test-code']))
            ->assertRedirect('/login/?google=expired&next=%2Fdashboard%2F');
        Http::assertNothingSent();
    }

    private function startGoogle(string $intent, string $next = '/dashboard/'): string
    {
        $response = $this->get(route('website.google.start', ['intent' => $intent, 'next' => $next]))->assertRedirect();
        $location = $response->headers->get('Location');
        $this->assertSame('accounts.google.com', parse_url($location, PHP_URL_HOST));
        parse_str(parse_url($location, PHP_URL_QUERY), $query);
        $this->assertSame('S256', $query['code_challenge_method']);
        $this->assertNotEmpty($query['code_challenge']);

        return $query['state'];
    }

    private function fakeGoogle(): void
    {
        Http::fake([
            'https://oauth2.googleapis.com/token' => function (ClientRequest $request) {
                $this->assertSame('test-code', $request['code']);
                $this->assertNotEmpty($request['code_verifier']);

                return Http::response(['access_token' => 'test-access-token']);
            },
            'https://openidconnect.googleapis.com/v1/userinfo' => Http::response([
                'sub' => 'google-subject-1', 'name' => 'Google Customer',
                'email' => 'google-customer@gmail.com', 'email_verified' => true,
            ]),
        ]);
    }
}
