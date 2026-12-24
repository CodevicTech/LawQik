<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class ConsoleAccess
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        abort_if(in_array($user->status,['suspended','banned'],true) && ! $request->routeIs('admin.logout'),403);
        if ($user->hasRole('admin') || $request->routeIs('admin.logout','admin.profile.*','admin.dashboard')) {
            return $next($request);
        }

        $permission = match (true) {
            $request->routeIs('admin.tickets.*','admin.complaints.*') => 'ticket.manage',
            $request->routeIs('admin.verifications.*') => 'lawyer.verify',
            $request->routeIs('admin.free-questions.*','admin.reviews.*') => 'community.moderate',
            $request->routeIs('admin.payments.refund') => 'payment.refund',
            $request->routeIs('admin.withdrawals.*') => 'payout.review',
            $request->routeIs('admin.payments.*','admin.refunds.*') && $request->isMethod('GET') => 'payment.view',
            $request->routeIs('admin.earnings.*') => 'ledger.view',
            $request->routeIs('admin.reconciliations.*') && $request->isMethod('GET') => 'reconciliation.view',
            $request->routeIs('admin.audit-logs.*') => 'audit.view',
            $request->routeIs('admin.written-advice.*') && $request->isMethod('GET') => 'written_advice.view',
            $request->routeIs('admin.consultations.*','admin.customers.*','admin.lawyers.*') && $request->isMethod('GET')
                && ! $request->routeIs('*.edit','*.create') => 'service_order.view',
            default => null,
        };
        abort_unless($permission && $user->hasPermissionTo($permission), 403);

        return $next($request);
    }
}
