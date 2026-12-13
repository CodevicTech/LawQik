<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Services\AdminService;

class AdminCustomerManagementTest extends AdminTestCase
{
    public function test_admin_can_list_and_filter_customers(): void
    {
        $admin = $this->adminUser();
        $visible = $this->userWithRoles(['customer'], ['name' => 'Visible Customer', 'email' => 'visible@example.test']);
        $hidden = $this->userWithRoles(['customer'], ['name' => 'Hidden Customer', 'email' => 'hidden@example.test']);
        app(AdminService::class)->setUserStatus($admin, $hidden, 'suspended');

        $this->actingAs($admin)
            ->get(route('admin.customers.index', ['q' => 'Visible']))
            ->assertOk()
            ->assertSee('Visible Customer')
            ->assertDontSee('Hidden Customer');

        $this->actingAs($admin)
            ->get(route('admin.customers.index', ['status' => 'suspended']))
            ->assertOk()
            ->assertSee('Hidden Customer')
            ->assertDontSee('Visible Customer');
    }

    public function test_admin_can_create_a_customer(): void
    {
        $admin = $this->adminUser();

        $response = $this->actingAs($admin)->post(route('admin.customers.store'), [
            'name' => 'New Customer',
            'email' => 'new.customer@example.test',
            'phone_e164' => '+919876540001',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'preferred_language' => 'en',
            'timezone' => 'UTC',
        ]);

        $customer = User::query()->where('email', 'new.customer@example.test')->firstOrFail();

        $response->assertRedirect(route('admin.customers.show', $customer));
        $this->assertDatabaseHas('users', [
            'id' => $customer->id,
            'account_type' => 'customer',
            'status' => 'active',
        ]);
        $this->assertDatabaseHas('customer_profiles', ['user_id' => $customer->id]);
        $this->assertTrue($customer->hasRole('customer'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'customer.created', 'subject_id' => $customer->id]);
    }

    public function test_customer_creation_validates_unique_email_and_password_confirmation(): void
    {
        $admin = $this->adminUser();
        $existing = $this->userWithRoles(['customer']);

        $this->actingAs($admin)
            ->post(route('admin.customers.store'), [
                'name' => 'Duplicate',
                'email' => $existing->email,
                'password' => 'password123',
                'password_confirmation' => 'mismatch',
            ])
            ->assertSessionHasErrors(['email', 'password']);
    }

    public function test_admin_can_update_customer_profile_and_status(): void
    {
        $admin = $this->adminUser();
        $customer = $this->userWithRoles(['customer'], ['email' => 'edit@example.test']);

        $this->actingAs($admin)
            ->put(route('admin.customers.update', $customer), [
                'name' => 'Updated Customer',
                'email' => 'updated@example.test',
                'phone_e164' => '+919876540002',
                'preferred_language' => 'en',
                'timezone' => 'Asia/Kolkata',
                'address' => '42 Court Road',
            ])
            ->assertRedirect(route('admin.customers.show', $customer));

        $this->assertDatabaseHas('users', [
            'id' => $customer->id,
            'name' => 'Updated Customer',
            'email' => 'updated@example.test',
            'timezone' => 'Asia/Kolkata',
        ]);
        $this->assertDatabaseHas('customer_profiles', [
            'user_id' => $customer->id,
            'address' => '42 Court Road',
        ]);

        $this->actingAs($admin)
            ->post(route('admin.customers.status', $customer), ['status' => 'suspended'])
            ->assertRedirect();

        $this->assertSame('suspended', $customer->fresh()->status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.status', 'subject_id' => $customer->id]);
    }

    public function test_admin_can_deactivate_a_customer(): void
    {
        $admin = $this->adminUser();
        $customer = $this->userWithRoles(['customer']);

        $this->actingAs($admin)
            ->delete(route('admin.customers.destroy', $customer))
            ->assertRedirect(route('admin.customers.index'));

        $this->assertSame('banned', $customer->fresh()->status);
    }
}
