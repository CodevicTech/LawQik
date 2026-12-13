<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Consultation;
use App\Models\ConsultationReview;
use App\Models\ConsultationType;
use App\Models\ExpertiseCategory;
use App\Models\ExpertiseSubcategory;
use App\Models\Notification;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Support\Str;

class AdminAdministrationTest extends AdminTestCase
{
    public function test_client_service_cards_are_published_to_the_client_app(): void
    {
        $cards = [];
        foreach (config('client_services') as $services) {
            foreach ($services as $position => $name) {
                $cards[Str::slug($name)] = [
                    'active' => true,
                    'position' => $position + 1,
                ];
            }
        }
        $cards['legal-guides'] = ['label' => 'Know Your Rights', 'active' => false, 'position' => 2];

        $this->actingAs($this->adminUser())
            ->put(route('admin.apps.service-cards'), ['cards' => $cards])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->getJson('/api/v1/apps/client/contacts')
            ->assertOk()
            ->assertJsonPath('data.service_cards.Legal Guides', [
                'label' => 'Know Your Rights', 'active' => false, 'position' => 2,
            ]);

        $this->getJson('/api/v1/apps/lawyer/contacts')
            ->assertOk()
            ->assertJsonPath('data.service_cards', []);
    }

    public function test_each_app_reads_its_own_admin_support_contacts(): void
    {
        $this->actingAs($this->adminUser());
        foreach (['client', 'lawyer'] as $app) {
            $this->get(route('admin.apps.customisation', $app))->assertOk();
            $this->put(route('admin.apps.save', $app), [
                'email' => $app.'@example.com',
                'whatsapp' => '+919876543210',
            ])->assertSessionHasNoErrors()->assertRedirect();
        }
        foreach (['client', 'lawyer'] as $app) {
            $this->getJson('/api/v1/apps/'.$app.'/contacts')->assertOk()
                ->assertJsonPath('data.email', $app.'@example.com')
                ->assertJsonPath('data.whatsapp', '+919876543210');
        }
    }

    public function test_admin_can_moderate_reviews_and_see_audit_trail(): void
    {
        $admin = $this->adminUser();
        $review = $this->makeReview();

        $this->actingAs($admin)
            ->get(route('admin.reviews.index'))
            ->assertOk()
            ->assertSee($review->consultation->public_id)
            ->assertSee('Excellent counsel');

        $this->actingAs($admin)
            ->post(route('admin.reviews.moderate', $review), ['decision' => 'hide'])
            ->assertRedirect();

        $this->assertSame('hidden', $review->fresh()->status);
        $this->assertSame($admin->id, $review->fresh()->moderated_by);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'review.hide',
            'subject_type' => ConsultationReview::class,
            'subject_id' => $review->id,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.audit-logs.index', ['action' => 'review.hide']))
            ->assertOk()
            ->assertSee('review.hide');

        $this->actingAs($admin)
            ->post(route('admin.reviews.moderate', $review), ['decision' => 'publish'])
            ->assertRedirect();

        $this->assertSame('published', $review->fresh()->status);
    }

    public function test_admin_can_send_and_list_notifications(): void
    {
        $admin = $this->adminUser();
        $customer = $this->userWithRoles(['customer'], ['email' => 'notify-customer@example.test']);

        $this->actingAs($admin)
            ->get(route('admin.notifications.index'))
            ->assertOk()
            ->assertSee('Send a notification');

        $this->actingAs($admin)
            ->post(route('admin.notifications.send'), [
                'user_id' => $customer->id,
                'event_type' => 'admin.announcement',
                'title' => 'Scheduled maintenance',
                'body' => 'The platform will be unavailable briefly.',
            ])
            ->assertRedirect();

        $notification = Notification::query()->where('user_id', $customer->id)->firstOrFail();
        $this->assertSame('sent', $notification->status);
        $this->assertSame('admin.announcement', $notification->event_type);

        $this->actingAs($admin)
            ->get(route('admin.notifications.index', ['status' => 'sent']))
            ->assertOk()
            ->assertSee('Scheduled maintenance');

        $this->assertDatabaseHas('audit_logs', ['action' => 'notification.sent', 'subject_id' => $customer->id]);
    }

    public function test_admin_can_update_platform_settings(): void
    {
        $admin = $this->adminUser();

        $this->actingAs($admin)
            ->get(route('admin.settings.index'))
            ->assertOk()
            ->assertSee('Platform settings');

        $this->actingAs($admin)
            ->put(route('admin.settings.update', 'platform.contact_email'), [
                'value' => json_encode(['email' => 'support@legaladvice.test']),
                'description' => 'Public support address',
                'is_public' => 1,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('system_settings', [
            'key' => 'platform.contact_email',
            'description' => 'Public support address',
            'is_public' => true,
            'updated_by' => $admin->id,
        ]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'setting.updated']);
    }

    public function test_admin_can_manage_admin_users_roles_and_permissions(): void
    {
        $admin = $this->adminUser();
        $staff = $this->staffUser();
        $permission = Permission::query()->firstOrFail();

        $this->actingAs($admin)
            ->get(route('admin.admin-users.index'))
            ->assertOk()
            ->assertSee($staff->email);

        $this->actingAs($admin)
            ->get(route('admin.admin-users.show', $staff))
            ->assertOk()
            ->assertSee('Manage role assignments');

        $this->actingAs($admin)
            ->post(route('admin.admin-users.roles', $staff), ['roles' => ['staff', 'finance']])
            ->assertRedirect();

        $this->assertSame(['finance', 'staff'], $staff->fresh()->roles()->pluck('name')->sort()->values()->all());
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.roles', 'subject_id' => $staff->id]);

        $role = Role::query()->where('name', 'staff')->firstOrFail();

        $this->actingAs($admin)
            ->get(route('admin.roles.index'))
            ->assertOk()
            ->assertSee('Roles & permissions');

        $this->actingAs($admin)
            ->put(route('admin.roles.permissions', $role), ['permissions' => [$permission->id]])
            ->assertRedirect();

        $this->assertTrue($role->fresh()->permissions->contains('id', $permission->id));
        $this->assertDatabaseHas('audit_logs', ['action' => 'role.permissions', 'subject_id' => $role->id]);
    }

    private function makeReview(): ConsultationReview
    {
        $customer = $this->userWithRoles(['customer'], ['email' => 'review-customer@example.test']);
        $lawyerUser = $this->userWithRoles(['lawyer'], [
            'account_type' => 'lawyer',
            'email' => 'review-lawyer@example.test',
        ]);
        $lawyer = $this->lawyerProfile($lawyerUser, ['display_name' => 'Reviewed Counsel']);
        $type = ConsultationType::query()->where('code', 'video')->firstOrFail();
        $category = ExpertiseCategory::query()->where('is_active', true)->firstOrFail();
        $subcategory = ExpertiseSubcategory::query()->where('category_id', $category->id)->firstOrFail();

        $consultation = Consultation::query()->create([
            'public_id' => (string) Str::ulid(),
            'customer_id' => $customer->id,
            'lawyer_profile_id' => $lawyer->id,
            'consultation_type_id' => $type->id,
            'category_id' => $category->id,
            'subcategory_id' => $subcategory->id,
            'mode' => 'appointment',
            'status' => 'completed',
            'expected_duration_minutes' => 30,
            'price_snapshot' => ['base_minor' => 100000],
            'total_minor' => 100000,
            'currency' => 'INR',
            'scheduled_at' => now()->subDay(),
        ]);

        return ConsultationReview::query()->create([
            'consultation_id' => $consultation->id,
            'customer_id' => $customer->id,
            'lawyer_profile_id' => $lawyer->id,
            'rating' => 5,
            'comment' => 'Excellent counsel and very clear advice.',
            'status' => 'pending',
        ]);
    }
}
