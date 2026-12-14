<?php

declare(strict_types=1);

namespace Tests\Feature;

class AdminAuthTest extends AdminTestCase
{
    public function test_login_page_is_available(): void
    {
        $this->get(route('admin.login'))
            ->assertOk()
            ->assertSee('SECURE ACCESS')
            ->assertSee('Sign in');
    }

    public function test_admin_can_authenticate_and_reach_dashboard(): void
    {
        $admin = $this->adminUser();

        $this->post(route('admin.login.store'), [
            'email' => $admin->email,
            'password' => 'password',
        ])->assertRedirect(route('admin.dashboard'));

        $this->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Operations dashboard');
    }

    public function test_customer_cannot_authenticate_to_admin_console(): void
    {
        $customer = $this->userWithRoles(['customer'], ['email' => 'customer@example.test']);

        $this->post(route('admin.login.store'), [
            'email' => $customer->email,
            'password' => 'password',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_guest_is_redirected_to_admin_login(): void
    {
        $this->get(route('admin.dashboard'))->assertRedirect(route('admin.login'));
    }

    public function test_existing_admin_password_changes_only_with_an_explicit_reset(): void
    {
        $admin = $this->adminUser();
        $originalHash = $admin->getAuthPassword();
        $arguments = [
            'email' => $admin->email,
            'name' => $admin->name,
            '--password' => 'NewTestPassword123!',
        ];

        $this->artisan('user:create-admin', $arguments)
            ->expectsOutput('Existing password retained. Use --reset-password to replace it.')
            ->doesntExpectOutput('Temporary password: NewTestPassword123!')
            ->assertSuccessful();

        $this->assertSame($originalHash, $admin->refresh()->getAuthPassword());

        $this->artisan('user:create-admin', $arguments + ['--reset-password' => true])
            ->expectsOutput('Temporary password: NewTestPassword123!')
            ->assertSuccessful();

        $this->post(route('admin.login.store'), [
            'email' => $admin->email,
            'password' => 'NewTestPassword123!',
        ])->assertRedirect(route('admin.dashboard'));
    }
}
