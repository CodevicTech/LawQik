<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\WrittenAdviceOrder;
use Illuminate\Http\Request;
use Illuminate\View\View;

class WrittenAdviceController extends Controller
{
    public function index(Request $request): View
    {
        $search = $request->string('q')->toString();
        $status = $request->string('status')->toString();

        $orders = WrittenAdviceOrder::query()
            ->with(['customer', 'lawyerProfile', 'subcategory', 'serviceOrder'])
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->when($search !== '', fn ($query) => $query->where(function ($query) use ($search): void {
                $query->where('public_id', 'ilike', '%'.$search.'%')
                    ->orWhere('subject', 'ilike', '%'.$search.'%')
                    ->orWhereHas('customer', fn ($customerQuery) => $customerQuery
                        ->where('name', 'ilike', '%'.$search.'%')
                        ->orWhere('email', 'ilike', '%'.$search.'%'))
                    ->orWhereHas('lawyerProfile', fn ($lawyerQuery) => $lawyerQuery->where('display_name', 'ilike', '%'.$search.'%'));
            }))
            ->latest()
            ->paginate(25)
            ->withQueryString();

        return view('admin.written-advice.index', [
            'orders' => $orders,
            'search' => $search,
            'status' => $status,
        ]);
    }

    public function show(WrittenAdviceOrder $order): View
    {
        $order->load([
            'customer',
            'lawyerProfile',
            'subcategory',
            'serviceOrder.payments',
            'serviceOrder.invoice',
            'messages',
            'serviceFee',
        ]);

        return view('admin.written-advice.show', [
            'order' => $order,
        ]);
    }
}
