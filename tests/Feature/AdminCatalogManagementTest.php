<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\City;
use App\Models\Country;
use App\Models\District;
use App\Models\ExpertiseCategory;
use App\Models\ExpertiseSubcategory;
use App\Models\State;

class AdminCatalogManagementTest extends AdminTestCase
{
    public function test_admin_can_manage_expertise_categories_and_subcategories(): void
    {
        $admin = $this->adminUser();

        $this->actingAs($admin)
            ->post(route('admin.categories.store'), [
                'name' => 'Custom Criminal Law',
                'description' => 'Criminal defence and prosecution.',
                'sort_order' => 7,
                'is_active' => 1,
            ])
            ->assertRedirect(route('admin.categories.index'));

        $category = ExpertiseCategory::query()->where('slug', 'custom-criminal-law')->firstOrFail();
        $this->assertDatabaseHas('expertise_categories', ['id' => $category->id, 'sort_order' => 7, 'is_active' => true]);

        $this->actingAs($admin)
            ->post(route('admin.subcategories.store'), [
                'category_id' => $category->id,
                'name' => 'Custom Bail Applications',
                'sort_order' => 1,
                'is_active' => 1,
            ])
            ->assertRedirect(route('admin.subcategories.index'));

        $subcategory = ExpertiseSubcategory::query()->where('slug', 'custom-bail-applications')->firstOrFail();

        $this->actingAs($admin)
            ->put(route('admin.subcategories.update', $subcategory), [
                'category_id' => $category->id,
                'name' => 'Bail & Remand',
                'sort_order' => 2,
                'is_active' => 1,
            ])
            ->assertRedirect(route('admin.subcategories.index'));

        $this->assertSame('Bail & Remand', $subcategory->fresh()->name);
        $this->assertSame(2, $subcategory->fresh()->sort_order);

        $this->actingAs($admin)
            ->get(route('admin.subcategories.index', ['q' => 'Bail']))
            ->assertOk()
            ->assertSee('Bail & Remand');
    }

    public function test_admin_can_manage_states_districts_and_cities(): void
    {
        $admin = $this->adminUser();
        $country = Country::query()->where('iso_code', 'IN')->firstOrFail();

        $this->actingAs($admin)
            ->post(route('admin.states.store'), [
                'country_id' => $country->id,
                'name' => 'Test Admin State',
                'code' => 'ZZ',
                'is_active' => 1,
            ])
            ->assertRedirect(route('admin.states.index'));

        $state = State::query()->where('code', 'ZZ')->firstOrFail();

        $this->actingAs($admin)
            ->post(route('admin.districts.store'), [
                'state_id' => $state->id,
                'name' => 'Test Admin District',
                'code' => 'ZD',
                'is_active' => 1,
            ])
            ->assertRedirect(route('admin.districts.index'));

        $district = District::query()->where('code', 'ZD')->firstOrFail();

        $this->actingAs($admin)
            ->post(route('admin.cities.store'), [
                'state_id' => $state->id,
                'district_id' => $district->id,
                'name' => 'Test Admin City',
                'latitude' => 12.9716,
                'longitude' => 77.5946,
                'is_active' => 1,
            ])
            ->assertRedirect(route('admin.cities.index'));

        $city = City::query()->where('name', 'Test Admin City')->firstOrFail();
        $this->assertDatabaseHas('cities', ['id' => $city->id, 'state_id' => $state->id, 'district_id' => $district->id]);

        $this->actingAs($admin)
            ->put(route('admin.cities.update', $city), [
                'state_id' => $state->id,
                'district_id' => $district->id,
                'name' => 'Updated City',
                'is_active' => 1,
            ])
            ->assertRedirect(route('admin.cities.index'));

        $this->assertSame('Updated City', $city->fresh()->name);
    }

    public function test_catalog_forms_validate_required_relations(): void
    {
        $admin = $this->adminUser();

        $this->actingAs($admin)
            ->post(route('admin.subcategories.store'), [
                'category_id' => 999999,
                'name' => 'Orphan Subcategory',
            ])
            ->assertSessionHasErrors('category_id');

        $this->actingAs($admin)
            ->post(route('admin.cities.store'), [
                'state_id' => 999999,
                'district_id' => 999999,
                'name' => 'Invalid City',
            ])
            ->assertSessionHasErrors(['state_id', 'district_id']);
    }

    public function test_locations_sidebar_link_reaches_state_management(): void
    {
        $this->actingAs($this->adminUser())
            ->get('/admin/locations')
            ->assertRedirect(route('admin.states.index'));
    }
}
