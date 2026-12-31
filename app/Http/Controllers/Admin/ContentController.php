<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ContentRequest;
use App\Models\CouponRedemption;
use App\Models\Faq;
use App\Models\HomepageBanner;
use App\Models\LegalSource;
use App\Models\PromotionalOffer;
use App\Models\StaticPage;
use App\Models\User;
use App\Services\BannerImageService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ContentController extends Controller
{
    public function __construct(private readonly BannerImageService $bannerImages) {}

    /**
     * @return array<string, array<string, mixed>>
     */
    private function configs(): array
    {
        return [
            'offers' => [
                'model' => PromotionalOffer::class,
                'title' => 'Offers & coupons',
                'singular' => 'offer',
                'columns' => ['code' => 'Code', 'title' => 'Title', 'discount_type' => 'Type', 'discount_value' => 'Value', 'used_count' => 'Used', 'is_active' => 'Active'],
                'fields' => ['code', 'title', 'description', 'discount_type', 'discount_value', 'max_discount_minor', 'min_order_minor', 'usage_limit', 'per_user_limit', 'starts_at', 'ends_at', 'applies_to_service', 'category_id', 'customer_group', 'first_purchase_only', 'minimum_quantity', 'combinable', 'campaign_budget_minor', 'is_active'],
                'boolean' => 'is_active',
                'booleans' => ['is_active', 'first_purchase_only', 'combinable'],
                'search' => ['code', 'title'],
            ],
            'banners' => [
                'model' => HomepageBanner::class,
                'title' => 'Homepage banners',
                'singular' => 'banner',
                'columns' => ['title' => 'Title', 'placement' => 'Placement', 'sort_order' => 'Order', 'is_active' => 'Active'],
                'fields' => ['title', 'subtitle', 'image_url', 'link_url', 'placement', 'sort_order', 'starts_at', 'ends_at', 'is_active'],
                'boolean' => 'is_active',
                'search' => ['title', 'subtitle'],
            ],
            'sources' => [
                'model' => LegalSource::class,
                'title' => 'AI legal sources',
                'singular' => 'legal source',
                'columns' => ['title' => 'Title', 'language' => 'Language', 'citation' => 'Citation', 'sort_order' => 'Order', 'is_active' => 'Active'],
                'fields' => ['title', 'url', 'description', 'language', 'citation', 'sort_order', 'is_active'],
                'boolean' => 'is_active',
                'search' => ['title', 'citation'],
            ],
            'faqs' => [
                'model' => Faq::class,
                'title' => 'FAQs',
                'singular' => 'FAQ',
                'columns' => ['question' => 'Question', 'category' => 'Category', 'sort_order' => 'Order', 'is_active' => 'Active'],
                'fields' => ['question', 'answer', 'category', 'sort_order', 'is_active'],
                'boolean' => 'is_active',
                'search' => ['question', 'answer'],
            ],
            'pages' => [
                'model' => StaticPage::class,
                'title' => 'Static pages',
                'singular' => 'page',
                'columns' => ['slug' => 'Slug', 'title' => 'Title', 'is_published' => 'Published'],
                'fields' => ['slug', 'title', 'body', 'meta_title', 'meta_description', 'is_published'],
                'boolean' => 'is_published',
                'search' => ['slug', 'title'],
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

        $placement = $resource === 'banners' ? $request->query('placement') : null;
        if (in_array($placement, ['home', 'lawyer_home', 'news', 'website_banner', 'website_hero'], true)) {
            $config['title'] = match ($placement) {
                'home' => 'Client home carousel',
                'news' => 'Client updates carousel',
                'website_banner' => 'Website banners',
                'website_hero' => 'Website hero images',
                default => 'Lawyer home carousel',
            };
        } else {
            $placement = null;
        }
        $records = $modelClass::query()
            ->when($placement, fn ($query) => $query->where('placement', $placement))
            ->when($search !== '', function ($query) use ($search, $config): void {
                $query->where(function ($query) use ($search, $config): void {
                    foreach ($config['search'] as $column) {
                        $query->orWhere($column, 'ilike', '%'.$search.'%');
                    }
                });
            })
            ->latest()
            ->paginate(25)
            ->withQueryString();

        return view('admin.content.index', [
            'records' => $records,
            'config' => $config,
            'search' => $search,
        ]);
    }

    public function create(string $resource): View
    {
        return view('admin.content.form', [
            'config' => $this->config($resource),
            'record' => null,
        ]);
    }

    public function redemptions(int $record): View
    {
        $offer = PromotionalOffer::query()->findOrFail($record);

        $redemptions = CouponRedemption::query()
            ->with(['user', 'payment'])
            ->where('coupon_id', $offer->id)
            ->latest('id')
            ->paginate(50);

        return view('admin.content.redemptions', [
            'offer' => $offer,
            'redemptions' => $redemptions,
        ]);
    }

    public function store(ContentRequest $request, string $resource): RedirectResponse
    {
        $config = $this->config($resource);
        $modelClass = $config['model'];
        $modelClass::query()->create($this->normalize(
            $this->dataFromRequest($request, $resource),
            $config['booleans'] ?? [$config['boolean']],
        ));

        return redirect()->route('admin.'.$resource.'.index')
            ->with('success', ucfirst($config['singular']).' created successfully.');
    }

    public function edit(int $record, string $resource): View
    {
        return view('admin.content.form', [
            'config' => $this->config($resource),
            'record' => $this->findRecord($resource, $record),
        ]);
    }

    public function update(ContentRequest $request, int $record, string $resource): RedirectResponse
    {
        $config = $this->config($resource);
        $model = $this->findRecord($resource, $record);
        $model->update($this->normalize(
            $this->dataFromRequest($request, $resource),
            $config['booleans'] ?? [$config['boolean']],
        ));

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
    private function dataFromRequest(ContentRequest $request, string $resource): array
    {
        $data = $request->validated();
        foreach (['starts_at', 'ends_at'] as $field) {
            if (filled($data[$field] ?? null)) {
                $data[$field] = CarbonImmutable::parse($data[$field], 'Asia/Kolkata')->utc();
            }
        }

        if ($resource === 'offers' && array_key_exists('recipient_email', $data)) {
            $metadata = $request->route('record') ? PromotionalOffer::findOrFail($request->route('record'))->metadata ?? [] : [];
            unset($metadata['recipient_id']);
            if (filled($data['recipient_email'])) {
                $recipient = User::where('account_type', 'customer')->where('status', 'active')->whereRaw('lower(email) = ?', [strtolower($data['recipient_email'])])->first();
                if (! $recipient) {
                    throw ValidationException::withMessages(['recipient_email' => 'Enter the registered email of an active customer.']);
                }
                $metadata['recipient_id'] = $recipient->id;
            }
            $data['metadata'] = $metadata;
            unset($data['recipient_email']);
        }
        if ($resource === 'banners' && $request->hasFile('image_file')) {
            $data['image_url'] = $this->bannerImages->store($request->file('image_file'), $request->user());
        }

        unset($data['image_file']);

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<int, string>  $booleanFields
     * @return array<string, mixed>
     */
    private function normalize(array $data, array $booleanFields): array
    {
        foreach ($booleanFields as $booleanField) {
            $data[$booleanField] = (bool) ($data[$booleanField] ?? false);
        }

        foreach (['description', 'subtitle', 'link_url', 'max_discount_minor', 'usage_limit', 'campaign_budget_minor', 'category_id', 'starts_at', 'ends_at', 'meta_title', 'meta_description'] as $field) {
            if (array_key_exists($field, $data) && $data[$field] === '') {
                $data[$field] = null;
            }
        }

        return $data;
    }
}
