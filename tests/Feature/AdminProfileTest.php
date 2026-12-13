<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\Hash;

class AdminProfileTest extends AdminTestCase
{
    public function test_admin_can_view_the_profile_editor(): void
    {
        $admin = $this->adminUser(['name' => 'Console Admin']);

        $this->actingAs($admin)
            ->get(route('admin.profile.edit'))
            ->assertOk()
            ->assertSee('My profile')
            ->assertSee('Console Admin')
            ->assertSee($admin->email);
    }

    public function test_admin_can_update_their_details_without_changing_email_or_password(): void
    {
        $admin = $this->adminUser(['name' => 'Old Name']);

        $this->actingAs($admin)
            ->put(route('admin.profile.update'), [
                'name' => 'New Name',
                'email' => $admin->email,
                'phone_e164' => '+919876543210',
                'preferred_language' => 'hi',
                'timezone' => 'Asia/Kolkata',
            ])
            ->assertRedirect(route('admin.profile.edit'))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('users', [
            'id' => $admin->id,
            'name' => 'New Name',
            'email' => $admin->email,
            'phone_e164' => '+919876543210',
            'preferred_language' => 'hi',
            'timezone' => 'Asia/Kolkata',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'profile.updated',
            'subject_id' => $admin->id,
        ]);
    }

    public function test_admin_can_change_email_with_the_current_password(): void
    {
        $admin = $this->adminUser(['email' => 'old.admin@example.test']);

        $this->actingAs($admin)
            ->put(route('admin.profile.update'), [
                'name' => $admin->name,
                'email' => 'new.admin@example.test',
                'preferred_language' => 'en',
                'timezone' => 'UTC',
                'current_password' => 'password',
            ])
            ->assertRedirect(route('admin.profile.edit'))
            ->assertSessionHasNoErrors();

        $admin->refresh();

        $this->assertSame('new.admin@example.test', $admin->email);
        $this->assertNull($admin->email_verified_at);
    }

    public function test_email_change_requires_the_current_password(): void
    {
        $admin = $this->adminUser(['email' => 'old.admin@example.test']);

        $this->actingAs($admin)
            ->put(route('admin.profile.update'), [
                'name' => $admin->name,
                'email' => 'new.admin@example.test',
                'preferred_language' => 'en',
                'timezone' => 'UTC',
            ])
            ->assertSessionHasErrors('current_password');

        $this->assertSame('old.admin@example.test', $admin->fresh()->email);
    }

    public function test_email_change_rejects_an_incorrect_current_password(): void
    {
        $admin = $this->adminUser(['email' => 'old.admin@example.test']);

        $this->actingAs($admin)
            ->put(route('admin.profile.update'), [
                'name' => $admin->name,
                'email' => 'new.admin@example.test',
                'current_password' => 'not-the-password',
            ])
            ->assertSessionHasErrors('current_password');

        $this->assertSame('old.admin@example.test', $admin->fresh()->email);
    }

    public function test_admin_can_change_password_with_the_current_password(): void
    {
        $admin = $this->adminUser();

        $this->actingAs($admin)
            ->put(route('admin.profile.update'), [
                'name' => $admin->name,
                'email' => $admin->email,
                'preferred_language' => 'en',
                'timezone' => 'UTC',
                'current_password' => 'password',
                'password' => 'new-password-123',
                'password_confirmation' => 'new-password-123',
            ])
            ->assertRedirect(route('admin.profile.edit'))
            ->assertSessionHasNoErrors();

        $this->assertTrue(Hash::check('new-password-123', $admin->fresh()->getAuthPassword()));
    }

    public function test_password_change_rejects_an_incorrect_current_password(): void
    {
        $admin = $this->adminUser();

        $this->actingAs($admin)
            ->put(route('admin.profile.update'), [
                'name' => $admin->name,
                'email' => $admin->email,
                'current_password' => 'not-the-password',
                'password' => 'new-password-123',
                'password_confirmation' => 'new-password-123',
            ])
            ->assertSessionHasErrors('current_password');

        $this->assertTrue(Hash::check('password', $admin->fresh()->getAuthPassword()));
    }

    public function test_password_confirmation_must_match(): void
    {
        $admin = $this->adminUser();

        $this->actingAs($admin)
            ->put(route('admin.profile.update'), [
                'name' => $admin->name,
                'email' => $admin->email,
                'current_password' => 'password',
                'password' => 'new-password-123',
                'password_confirmation' => 'different-password',
            ])
            ->assertSessionHasErrors('password');

        $this->assertTrue(Hash::check('password', $admin->fresh()->getAuthPassword()));
    }

    public function test_email_must_be_unique(): void
    {
        $admin = $this->adminUser();
        $other = $this->userWithRoles(['staff'], ['email' => 'taken@example.test']);

        $this->actingAs($admin)
            ->put(route('admin.profile.update'), [
                'name' => $admin->name,
                'email' => $other->email,
                'current_password' => 'password',
            ])
            ->assertSessionHasErrors('email');

        $this->assertNotSame($other->email, $admin->fresh()->email);
    }

    public function test_non_admin_roles_cannot_open_the_profile_editor(): void
    {
        $customer = $this->userWithRoles(['customer']);

        $this->actingAs($customer)
            ->get(route('admin.profile.edit'))
            ->assertForbidden();
    }
}
