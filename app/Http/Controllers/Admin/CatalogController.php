<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CatalogRequest;
use App\Models\City;
use App\Models\Country;
use App\Models\District;
use App\Models\ExpertiseCategory;
use App\Models\ExpertiseSubcategory;
use App\Models\State;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class CatalogController extends Controller
{
    /**
     * @return array<string, array<string, mixed>>
     */
    private function configs(): array
    {
        return [
            'categories' => [
                'model' => ExpertiseCategory::class,
                'title' => 'Expertise categories',
                'singular' => 'category',
                'columns' => ['name' => 'Name', 'slug' => 'Slug', 'sort_order' => 'Order', 'is_active' => 'Active'],
                'fields' => ['name', 'slug', 'description', 'icon_path', 'sort_order', 'is_active'],
                'with' => [],
            ],
            'subcategories' => [
                'model' => ExpertiseSubcategory::class,
                'title' => 'Expertise subcategories',
                'singular' => 'subcategory',
                'columns' => ['name' => 'Name', 'category_id' => 'Category', 'slug' => 'Slug', 'is_active' => 'Active'],
                'fields' => ['category_id', 'name', 'slug', 'description', 'sort_order', 'is_active'],
                'with' => ['category'],
            ],
            'states' => [
                'model' => State::class,
                'title' => 'States',
                'singular' => 'state',
                'columns' => ['name' => 'Name', 'code' => 'Code', 'country_id' => 'Country', 'is_active' => 'Active'],
                'fields' => ['country_id', 'name', 'code', 'is_active'],
                'with' => ['country'],
            ],
            'districts' => [
                'model' => District::class,
                'title' => 'Districts',
                'singular' => 'district',
                'columns' => ['name' => 'Name', 'code' => 'Code', 'state_id' => 'State', 'is_active' => 'Active'],
                'fields' => ['state_id', 'name', 'code', 'is_active'],
                'with' => ['state'],
            ],
            'cities' => [
                'model' => City::class,
                'title' => 'Cities',
                'singular' => 'city',
                'columns' => ['name' => 'Name', 'state_id' => 'State', 'district_id' => 'District', 'is_active' => 'Active'],
                'fields' => ['district_id', 'state_id', 'name', 'latitude', 'longitude', 'is_active'],
                'with' => ['state', 'district'],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function config(string $resource): array
    {
        $config = $this->configs()[$resource] ?? abort(404);
        $config['resource'] = $resource;

        return $config;
    }

    private function findRecord(string $resource, int $record): Model
    {
        $modelClass = $this->config($resource)['model'];

        return $modelClass::query()->findOrFail($record);
    }

    public function index(Request $request, string $resource): View
    {
        $config = $this->config($resource);
        $search = $request->string('q')->toString();
        $modelClass = $config['model'];

        $records = $modelClass::query()
            ->with($config['with'])
            ->when($search !== '', fn ($query) => $query->where('name', 'ilike', '%'.$search.'%'))
            ->orderBy($this->hasColumn($modelClass, 'sort_order') ? 'sort_order' : 'name')
            ->paginate(25)
            ->withQueryString();

        return view('admin.catalog.index', [
            'records' => $records,
            'config' => $config,
            'search' => $search,
        ]);
    }

    public function create(string $resource): View
    {
        return view('admin.catalog.form', [
            'config' => $this->config($resource),
            'record' => null,
            'options' => $this->options($resource),
        ]);
    }

    public function store(CatalogRequest $request, string $resource): RedirectResponse
    {
        $config = $this->config($resource);
        $data = $request->validated();
        $modelClass = $config['model'];

        if (in_array('slug', $config['fields'], true) && empty($data['slug'])) {
            $data['slug'] = Str::slug($data['name']);
        }

        $modelClass::query()->create($data);

        return redirect()->route('admin.'.$resource.'.index')
            ->with('success', ucfirst($config['singular']).' created successfully.');
    }

    public function edit(int $record, string $resource): View
    {
        return view('admin.catalog.form', [
            'config' => $this->config($resource),
            'record' => $this->findRecord($resource, $record),
            'options' => $this->options($resource),
        ]);
    }

    public function update(CatalogRequest $request, int $record, string $resource): RedirectResponse
    {
        $config = $this->config($resource);
        $model = $this->findRecord($resource, $record);
        $data = $request->validated();

        if (in_array('slug', $config['fields'], true) && empty($data['slug'])) {
            $data['slug'] = Str::slug($data['name']);
        }

        if (! array_key_exists('is_active', $data)) {
            unset($data['is_active']);
        }

        $model->update($data);

        return redirect()->route('admin.'.$resource.'.index')
            ->with('success', ucfirst($config['singular']).' updated successfully.');
    }

    public function destroy(int $record, string $resource): RedirectResponse
    {
        $config = $this->config($resource);
        $this->findRecord($resource, $record)->delete();

        return redirect()->route('admin.'.$resource.'.index')
            ->with('success', ucfirst($config['singular']).' removed.');
    }

    /**
     * @return array<string, mixed>
     */
    private function options(string $resource): array
    {
        return match ($resource) {
            'subcategories' => [
                'category_id' => ExpertiseCategory::query()->orderBy('name')->pluck('name', 'id'),
            ],
            'states' => [
                'country_id' => Country::query()->orderBy('name')->pluck('name', 'id'),
            ],
            'districts' => [
                'state_id' => State::query()->orderBy('name')->pluck('name', 'id'),
            ],
            'cities' => [
                'state_id' => State::query()->orderBy('name')->pluck('name', 'id'),
                'district_id' => District::query()->orderBy('name')->pluck('name', 'id'),
            ],
            default => [],
        };
    }

    /**
     * @param  class-string<Model>  $modelClass
     */
    private function hasColumn(string $modelClass, string $column): bool
    {
        return in_array($column, $modelClass::query()->getModel()->getFillable(), true);
    }
}
