<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\PayoutAccount;
use App\Models\WithdrawalRequest;
use App\Services\LedgerService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminRoleMatrixTest extends TestCase
{
    /**
     * Discovered from routes/api.php:
     * - /api/v1/admin/* is behind auth:sanctum + role:admin|staff|finance.
     * - Withdrawal review/mark-paid routes are inside that same group; no extra finance-only middleware found.
     * - Customer/lawyer should be forbidden from all /api/v1/admin/* endpoints.
     */
    public function test_customer_and_lawyer_cannot_reach_admin_api_endpoints(): void
    {
        $this->seed();

        $customer = $this->userWithRoles(['customer'], ['email' => $this->uniqueEmail('customer')]);
        $lawyer = $this->userWithRoles(['lawyer'], ['email' => $this->uniqueEmail('lawyer')]);
        $this->lawyerProfile($lawyer);

        $endpoints = $this->adminEndpoints();

        foreach ([$customer, $lawyer] as $user) {
            foreach ($endpoints as [$method, $uri, $payload]) {
                auth()->forgetGuards();
                $this->flushHeaders();

                $response = $this->actingAs($user, 'sanctum')->json($method, $uri, $payload);
                $response->assertForbidden();
            }
        }
    }

    public function test_customer_and_lawyer_cannot_reach_withdrawal_review_routes(): void
    {
        $this->seed();

        $customer = $this->userWithRoles(['customer'], ['email' => $this->uniqueEmail('customer-wd')]);
        $lawyer = $this->userWithRoles(['lawyer'], ['email' => $this->uniqueEmail('lawyer-wd')]);
        $this->lawyerProfile($lawyer);

        $withdrawal = $this->createWithdrawalRequest();

        $routes = [
            ['POST', '/api/v1/admin/withdrawals/'.$withdrawal->public_id.'/review', ['decision' => 'approve']],
            ['POST', '/api/v1/admin/withdrawals/'.$withdrawal->public_id.'/mark-paid', ['reference' => 'REF-123']],
        ];

        foreach ([$customer, $lawyer] as $user) {
            foreach ($routes as [$method, $uri, $payload]) {
                auth()->forgetGuards();
                $this->flushHeaders();

                $this->actingAs($user, 'sanctum')
                    ->json($method, $uri, $payload)
                    ->assertForbidden();
            }
        }
    }

    public function test_authorized_admin_staff_finance_roles_can_reach_intended_admin_endpoints(): void
    {
        $this->seed();

        $admin = $this->userWithRoles(['admin'], ['account_type' => 'staff', 'email' => $this->uniqueEmail('admin')]);
        $staff = $this->userWithRoles(['staff'], ['account_type' => 'staff', 'email' => $this->uniqueEmail('staff')]);
        $finance = $this->userWithRoles(['finance'], ['account_type' => 'staff', 'email' => $this->uniqueEmail('finance')]);

        $getEndpoints = [
            '/api/v1/admin/dashboard',
            '/api/v1/admin/verifications',
            '/api/v1/admin/users',
            '/api/v1/admin/reviews',
            '/api/v1/admin/consultations',
            '/api/v1/admin/payments',
            '/api/v1/admin/withdrawals',
            '/api/v1/admin/audit-logs',
            '/api/v1/admin/webhook-events',
            '/api/v1/admin/settings',
        ];

        foreach ([$admin, $finance] as $user) {
            foreach ($getEndpoints as $uri) {
                auth()->forgetGuards();
                $this->flushHeaders();

                $this->actingAs($user, 'sanctum')
                    ->getJson($uri)
                    ->assertOk()
                    ->assertJsonPath('success', true);
            }
        }

        $withdrawal = $this->createWithdrawalRequest();

        foreach ([$admin, $finance] as $user) {
            auth()->forgetGuards();
            $this->flushHeaders();

            $reviewed = $this->actingAs($user, 'sanctum')
                ->postJson('/api/v1/admin/withdrawals/'.$withdrawal->public_id.'/review', [
                    'decision' => 'approve',
                    'notes' => 'Reviewed by '.$user->email,
                ]);

            $this->assertContains($reviewed->status(), [200, 409, 422], 'Unexpected status for withdrawal review by '.$user->email);

            if ($reviewed->status() === 200) {
                $withdrawal->refresh();
                auth()->forgetGuards();
                $this->flushHeaders();

                $paid = $this->actingAs($user, 'sanctum')
                    ->postJson('/api/v1/admin/withdrawals/'.$withdrawal->public_id.'/mark-paid', [
                        'reference' => 'REF-'.Str::upper(Str::random(8)),
                    ]);
                $this->assertContains($paid->status(), [200, 409, 422], 'Unexpected status for mark-paid by '.$user->email);
                if ($paid->status() === 200) {
                    $withdrawal = $this->createWithdrawalRequest();
                }
            }
        }

        // Route middleware allows staff in /api/v1/admin/*, but PayoutService restricts review/mark-paid to admin|finance.
        auth()->forgetGuards();
        $this->flushHeaders();
        $this->actingAs($staff, 'sanctum')
            ->postJson('/api/v1/admin/withdrawals/'.$withdrawal->public_id.'/review', ['decision' => 'approve'])
            ->assertForbidden();
        auth()->forgetGuards();
        $this->flushHeaders();
        $this->actingAs($staff, 'sanctum')
            ->postJson('/api/v1/admin/withdrawals/'.$withdrawal->public_id.'/mark-paid', ['reference' => 'REF-STAFF'])
            ->assertForbidden();
    }

    /**
     * @return array<int, array{0:string,1:string,2:array<string,mixed>}>
     */
    private function adminEndpoints(): array
    {
        return [
            ['GET', '/api/v1/admin/dashboard', []],
            ['GET', '/api/v1/admin/verifications', []],
            ['GET', '/api/v1/admin/users', []],
            ['GET', '/api/v1/admin/reviews', []],
            ['GET', '/api/v1/admin/consultations', []],
            ['GET', '/api/v1/admin/payments', []],
            ['GET', '/api/v1/admin/withdrawals', []],
            ['GET', '/api/v1/admin/audit-logs', []],
            ['GET', '/api/v1/admin/webhook-events', []],
            ['GET', '/api/v1/admin/settings', []],
        ];
    }

    private function createWithdrawalRequest(): WithdrawalRequest
    {
        $lawyer = $this->userWithRoles(['lawyer'], ['account_type' => 'lawyer', 'email' => $this->uniqueEmail('wd-lawyer')]);
        $profile = $this->lawyerProfile($lawyer);

        $this->app->make(LedgerService::class)->ensureWallet($profile->id, 'INR');
        DB::table('lawyer_wallets')->where('lawyer_profile_id', $profile->id)->update([
            'available_minor' => 100000,
            'lifetime_earned_minor' => 100000,
        ]);

        $account = PayoutAccount::query()->create([
            'lawyer_profile_id' => $profile->id,
            'type' => 'bank',
            'label' => 'Primary',
            'holder_name' => 'Lawyer',
            'account_number' => '1234567890'.random_int(100, 999),
            'ifsc' => 'SBIN0001234',
            'bank_name' => 'SBI',
            'currency' => 'INR',
            'is_default' => true,
            'is_verified' => true,
            'status' => 'active',
        ]);

        return WithdrawalRequest::query()->create([
            'lawyer_profile_id' => $profile->id,
            'payout_account_id' => $account->id,
            'amount_minor' => 10000,
            'fee_minor' => 0,
            'net_minor' => 10000,
            'currency' => 'INR',
            'status' => 'requested',
            'requested_at' => now(),
        ]);
    }

    private function uniqueEmail(string $prefix): string
    {
        return $prefix.'-'.Str::lower(Str::random(12)).'@example.test';
    }
}
