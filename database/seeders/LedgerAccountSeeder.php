<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\LedgerAccount;
use Illuminate\Database\Seeder;

class LedgerAccountSeeder extends Seeder
{
    public function run(): void
    {
        $accounts = [
            ['code' => 'platform_commission', 'name' => 'Platform Commission', 'type' => 'revenue', 'owner_type' => 'platform'],
            ['code' => 'platform_payable_lawyer', 'name' => 'Platform Payable To Lawyer', 'type' => 'liability', 'owner_type' => 'platform'],
            ['code' => 'gateway_fee', 'name' => 'Gateway Fees', 'type' => 'expense', 'owner_type' => 'gateway'],
            ['code' => 'tax_payable', 'name' => 'Tax Payable', 'type' => 'liability', 'owner_type' => 'tax_authority'],
            ['code' => 'customer_receivable', 'name' => 'Customer Receivable', 'type' => 'asset', 'owner_type' => 'customer'],
            ['code' => 'refund_expense', 'name' => 'Refund Expense', 'type' => 'expense', 'owner_type' => 'platform'],
        ];

        foreach ($accounts as $account) {
            LedgerAccount::query()->updateOrCreate(
                ['code' => $account['code']],
                $account + ['owner_id' => null, 'currency' => 'INR', 'is_active' => true],
            );
        }
    }
}
