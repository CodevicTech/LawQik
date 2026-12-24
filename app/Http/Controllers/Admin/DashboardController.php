<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Consultation;
use App\Models\LawyerProfile;
use App\Models\Payment;
use App\Services\AdminService;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __construct(private readonly AdminService $adminService) {}

    public function __invoke(): View
    {
        if (! auth()->user()->hasRole('admin')) {
            return view('admin.staff');
        }

        $summary = $this->adminService->dashboard();

        $months = collect(range(5, 0))->map(fn (int $offset) => now()->startOfMonth()->subMonths($offset));

        $revenueSeries = $months->map(fn ($month) => (int) Payment::query()
            ->where('status', 'captured')
            ->whereYear('created_at', $month->year)
            ->whereMonth('created_at', $month->month)
            ->sum('total_minor'));

        $consultationSeries = $months->map(fn ($month) => Consultation::query()
            ->whereYear('created_at', $month->year)
            ->whereMonth('created_at', $month->month)
            ->count());

        $statusBreakdown = Consultation::query()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->orderBy('status')
            ->pluck('total', 'status');

        $recentConsultations = Consultation::query()
            ->with(['customer', 'lawyerProfile'])
            ->latest()
            ->limit(6)
            ->get();

        $pendingVerifications = LawyerProfile::query()
            ->with('user')
            ->whereIn('verification_status', ['draft','submitted','under_review'])
            ->latest()
            ->limit(5)
            ->get();

        return view('admin.dashboard', [
            'summary' => $summary,
            'queues' => app(OperationsController::class)->queues(),
            'chartLabels' => $months->map(fn ($month) => $month->format('M Y'))->all(),
            'revenueSeries' => $revenueSeries->all(),
            'consultationSeries' => $consultationSeries->all(),
            'statusBreakdown' => $statusBreakdown,
            'recentConsultations' => $recentConsultations,
            'pendingVerifications' => $pendingVerifications,
        ]);
    }
}
