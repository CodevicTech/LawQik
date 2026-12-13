<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DocumentAnalysisOrder;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DocumentAnalysisController extends Controller
{
    public function index(Request $request): View
    {
        $status = $request->string('status')->toString();
        $search = $request->string('q')->toString();

        $orders = DocumentAnalysisOrder::query()
            ->with(['user', 'lawyer', 'serviceOrder', 'result'])
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->when($search !== '', fn ($query) => $query->where(function ($query) use ($search): void {
                $query->where('public_id', 'ilike', '%'.$search.'%')
                    ->orWhereHas('user', fn ($userQuery) => $userQuery->where('name', 'ilike', '%'.$search.'%')
                        ->orWhere('email', 'ilike', '%'.$search.'%'));
            }))
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        return view('admin.document-analysis.index', [
            'orders' => $orders,
            'status' => $status,
            'search' => $search,
        ]);
    }

    public function show(DocumentAnalysisOrder $documentAnalysis): View
    {
        $documentAnalysis->load(['user', 'lawyer', 'serviceOrder.payments', 'result']);

        return view('admin.document-analysis.show', ['order' => $documentAnalysis]);
    }
}
