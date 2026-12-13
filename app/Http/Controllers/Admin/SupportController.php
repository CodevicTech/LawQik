<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Dispute;
use App\Models\Ticket;
use App\Models\User;
use App\Services\SupportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SupportController extends Controller
{
    public function __construct(private readonly SupportService $supportService) {}

    public function complaints(Request $request): View
    {
        $status = $request->string('status')->toString();

        $disputes = Dispute::query()
            ->with(['consultation.customer', 'consultation.lawyerProfile', 'opener'])
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->latest()
            ->paginate(25)
            ->withQueryString();

        return view('admin.support.complaints', ['disputes' => $disputes, 'status' => $status]);
    }

    public function complaint(Dispute $dispute): View
    {
        $dispute->load(['consultation.customer', 'consultation.lawyerProfile', 'opener', 'tickets']);

        return view('admin.support.complaint', ['dispute' => $dispute]);
    }

    public function resolveComplaint(Request $request, Dispute $dispute): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'in:resolve,reject'],
            'summary' => ['required', 'string', 'max:2000'],
        ]);

        $this->supportService->resolveDispute(auth()->user(), $dispute, $data['decision'], [
            'summary' => $data['summary'],
            'resolved_by_admin' => true,
        ]);

        return back()->with('success', 'Complaint '.($data['decision'] === 'resolve' ? 'resolved' : 'rejected').'.');
    }

    public function tickets(Request $request): View
    {
        $status = $request->string('status')->toString();

        $tickets = Ticket::query()
            ->with(['user', 'assignee', 'dispute'])
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->latest()
            ->paginate(25)
            ->withQueryString();

        return view('admin.support.tickets', ['tickets' => $tickets, 'status' => $status]);
    }

    public function ticket(Ticket $ticket): View
    {
        $ticket->load(['user', 'assignee', 'dispute', 'messages.sender']);

        return view('admin.support.ticket', [
            'ticket' => $ticket,
            'agents' => User::query()->whereHas('roles', fn ($query) => $query->whereIn('name', ['admin', 'staff']))
                ->orderBy('name')->get(),
        ]);
    }

    public function assignTicket(Request $request, Ticket $ticket): RedirectResponse
    {
        $data = $request->validate([
            'assignee_id' => ['required', 'exists:users,id'],
        ]);

        $this->supportService->assignTicket(auth()->user(), $ticket, (int) $data['assignee_id']);

        return back()->with('success', 'Ticket assigned.');
    }

    public function replyTicket(Request $request, Ticket $ticket): RedirectResponse
    {
        $data = $request->validate([
            'body' => ['required', 'string', 'max:5000'],
            'is_internal' => ['sometimes', 'boolean'],
        ]);

        $this->supportService->addMessage(auth()->user(), $ticket, [
            'body' => $data['body'],
            'is_internal' => (bool) ($data['is_internal'] ?? false),
        ]);

        return back()->with('success', 'Ticket reply added.');
    }

    public function closeTicket(Ticket $ticket): RedirectResponse
    {
        $this->supportService->closeTicket(auth()->user(), $ticket);

        return back()->with('success', 'Ticket closed.');
    }
}
