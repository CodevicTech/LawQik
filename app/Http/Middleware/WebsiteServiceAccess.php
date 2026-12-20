<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Exceptions\ApiException;
use App\Models\Consultation;
use App\Models\Payment;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class WebsiteServiceAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $customer = $request->user('customer-web');
        if ($customer === null) {
            throw ApiException::unauthorized('Sign in to use this service.');
        }
        if ($customer->account_type !== 'customer' || ! $customer->hasRole('customer')
            || in_array($customer->status, ['suspended', 'banned'], true)) {
            throw ApiException::forbidden('An active customer account is required.');
        }

        $request->setUserResolver(fn () => $customer);

        if ($request->routeIs('website.data.chat.create', 'website.data.chat.appointment', 'website.data.chat.quote')
            && $request->input('consultation_type_code') !== 'chat') {
            throw ApiException::forbidden('Audio and video consultations are available in the LawQik app.');
        }

        $consultation = $request->route('consultation');
        if ($request->routeIs('website.data.chat.payment')) {
            $consultation = Consultation::query()->findOrFail($request->integer('consultation_id'));
        }

        if ($consultation !== null) {
            $consultation = $consultation instanceof Consultation ? $consultation : Consultation::query()->where('public_id', $consultation)->firstOrFail();
            abort_unless($consultation->customer_id === $customer->id, 404);
            if ($consultation->consultationType?->code !== 'chat' && ! $request->routeIs('website.data.chat.invoice')) {
                throw ApiException::forbidden('Continue this consultation in the LawQik app.');
            }
        }

        $payment = $request->route('payment');
        if ($payment instanceof Payment) {
            abort_unless($payment->customer_id === $customer->id, 404);
            abort_if($payment->provider === 'manual', 403, 'Manual payments must be confirmed by staff.');
            abort_if($payment->consultation_id !== null && $payment->consultation?->consultationType?->code !== 'chat', 403, 'Continue this consultation in the LawQik app.');
        }

        return $next($request);
    }
}
