<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

class RbacSeeder extends Seeder
{
    /**
     * @return array<string, array<int, string>>
     */
    private function permissions(): array
    {
        return [
            'customer' => ['profile.view', 'profile.update', 'document.upload', 'consultation.create', 'consultation.view', 'consultation.cancel', 'payment.create', 'refund.request', 'review.create', 'ticket.create', 'service_order.create', 'service_order.view', 'written_advice.create', 'written_advice.view'],
            'lawyer' => ['profile.view', 'profile.update', 'document.upload', 'availability.manage', 'consultation.view', 'consultation.offer', 'consultation.chat', 'payout.manage', 'written_advice.view', 'written_advice.respond', 'written_advice.deliver', 'lawyer_price.request', 'lawyer_price.view'],
            'staff' => ['lawyer.verify', 'ticket.manage', 'audit.view', 'service_order.view', 'written_advice.view', 'lawyer_price.view'],
            'finance' => ['payment.view', 'payment.refund', 'payout.review', 'reconciliation.view', 'ledger.view', 'service_order.view', 'written_advice.view'],
            'admin' => ['*'],
        ];
    }

    /**
     * Administrative-only permissions are not assigned to non-admin roles.
     *
     * @return array<int, string>
     */
    private function adminPermissions(): array
    {
        return [
            'api_settings.manage',
            'lawyer_price.approve',
            'pricing_floor.manage',
        ];
    }

    public function run(): void
    {
        $definitions = [
            'customer' => 'Customer account',
            'lawyer' => 'Verified lawyer account',
            'staff' => 'Operations staff',
            'finance' => 'Finance operations',
            'admin' => 'System administrator',
        ];

        foreach ($definitions as $name => $description) {
            Role::query()->updateOrCreate(
                ['name' => $name],
                [
                    'guard_name' => 'api',
                    'display_name' => ucfirst($name),
                    'description' => $description,
                    'is_system' => true,
                ],
            );
        }

        foreach ($this->permissions() as $group => $names) {
            if ($names === ['*']) {
                continue;
            }

            foreach ($names as $name) {
                Permission::query()->updateOrCreate(
                    ['name' => $name],
                    [
                        'guard_name' => 'api',
                        'group' => $group,
                        'description' => str_replace('.', ' ', ucfirst($name)),
                    ],
                );
            }
        }

        foreach ($this->adminPermissions() as $name) {
            Permission::query()->updateOrCreate(
                ['name' => $name],
                [
                    'guard_name' => 'api',
                    'group' => 'admin',
                    'description' => str_replace('.', ' ', ucfirst($name)),
                ],
            );
        }

        Role::query()->where('name', 'admin')->firstOrFail()
            ->permissions()->sync(Permission::query()->pluck('id')->all());

        foreach ($this->permissions() as $roleName => $names) {
            if ($roleName === 'admin') {
                continue;
            }

            Role::query()->where('name', $roleName)->firstOrFail()
                ->permissions()->sync(Permission::query()->whereIn('name', $names)->pluck('id')->all());
        }
    }
}
