<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AiCreditPackage;
use App\Models\AiUsageLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AiCreditController extends Controller
{
    public function index(): View
    {
        $packages = AiCreditPackage::query()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->paginate(25);

        return view('admin.ai-credits.index', ['packages' => $packages]);
    }

    public function create(): View
    {
        return view('admin.ai-credits.form', ['packageModel' => null]);
    }

    public function store(Request $request): RedirectResponse
    {
        AiCreditPackage::query()->create($this->validated($request));

        return redirect()->route('admin.ai-credits.index')
            ->with('success', 'AI credit package created successfully.');
    }

    public function edit(AiCreditPackage $aiCredit): View
    {
        return view('admin.ai-credits.form', ['packageModel' => $aiCredit]);
    }

    public function update(Request $request, AiCreditPackage $aiCredit): RedirectResponse
    {
        $aiCredit->update($this->validated($request));

        return redirect()->route('admin.ai-credits.index')
            ->with('success', 'AI credit package updated successfully.');
    }

    public function destroy(AiCreditPackage $aiCredit): RedirectResponse
    {
        $aiCredit->update(['is_active' => false]);

        return redirect()->route('admin.ai-credits.index')
            ->with('success', 'AI credit package deactivated.');
    }

    public function usage(Request $request): View
    {
        $search = $request->string('q')->toString();

        $logs = AiUsageLog::query()
            ->with('user')
            ->when($search !== '', fn ($query) => $query->where(function ($query) use ($search): void {
                $query->where('provider', 'ilike', '%'.$search.'%')
                    ->orWhere('model', 'ilike', '%'.$search.'%')
                    ->orWhereHas('user', fn ($userQuery) => $userQuery->where('email', 'ilike', '%'.$search.'%'));
            }))
            ->latest('id')
            ->paginate(50)
            ->withQueryString();

        $totals = [
            'requests' => (int) AiUsageLog::query()->count(),
            'successful' => (int) AiUsageLog::query()->where('status', AiUsageLog::STATUS_SUCCESS)->count(),
            'failed' => (int) AiUsageLog::query()->where('status', AiUsageLog::STATUS_FAILED)->count(),
            'refused' => (int) AiUsageLog::query()->where('status', AiUsageLog::STATUS_REFUSED)->count(),
            'tokens' => (int) AiUsageLog::query()->sum('prompt_tokens') + (int) AiUsageLog::query()->sum('completion_tokens'),
            'cost_minor' => (int) AiUsageLog::query()->sum('cost_minor'),
        ];

        return view('admin.ai-credits.usage', [
            'logs' => $logs,
            'search' => $search,
            'totals' => $totals,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:40', 'regex:/^[A-Za-z0-9_-]+$/'],
            'name' => ['required', 'string', 'max:150'],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'credits' => ['required', 'integer', 'min:1'],
            'price_minor' => ['required', 'integer', 'min:0'],
            'currency' => ['required', 'string', 'size:3'],
            'validity_days' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $data['code'] = mb_strtoupper((string) $data['code']);
        $data['description'] = $data['description'] ?? null;
        $data['validity_days'] = $data['validity_days'] ?? null;
        $data['sort_order'] = (int) ($data['sort_order'] ?? 0);
        $data['is_active'] = (bool) ($data['is_active'] ?? false);

        return $data;
    }
}
