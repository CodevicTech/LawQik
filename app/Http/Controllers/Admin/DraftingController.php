<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DraftingOrder;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DraftingController extends Controller
{
    public function index(Request $request): View
    {
        $status = $request->string('status')->toString();
        $search = $request->string('q')->toString();

        $orders = DraftingOrder::query()
            ->with(['user', 'lawyer', 'serviceOrder', 'versions'])
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->when($search !== '', fn ($query) => $query->where(function ($query) use ($search): void {
                $query->where('public_id', 'ilike', '%'.$search.'%')
                    ->orWhere('draft_type', 'ilike', '%'.$search.'%')
                    ->orWhereHas('user', fn ($userQuery) => $userQuery->where('name', 'ilike', '%'.$search.'%')
                        ->orWhere('email', 'ilike', '%'.$search.'%'));
            }))
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        return view('admin.drafting.index', [
            'orders' => $orders,
            'status' => $status,
            'search' => $search,
        ]);
    }

    public function show(DraftingOrder $drafting): View
    {
        $drafting->load(['user', 'lawyer', 'serviceOrder.payments', 'versions']);

        return view('admin.drafting.show', ['order' => $drafting]);
    }
}
