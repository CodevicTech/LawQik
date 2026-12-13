<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\Consultation;
use App\Models\Dispute;
use App\Models\ServiceOrder;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SupportService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function createTicket(User $user, array $data): Ticket
    {
        if (isset($data['dispute_id'])) {
            $dispute = Dispute::query()->findOrFail($data['dispute_id']);
            if (! $this->isDisputeParticipant($user, $dispute)) {
                throw ApiException::forbidden();
            }
        }

        return DB::transaction(function () use ($user, $data): Ticket {
            $ticket = Ticket::query()->create([
                'public_id' => (string) Str::ulid(),
                'user_id' => $user->id,
                'dispute_id' => $data['dispute_id'] ?? null,
                'subject' => $data['subject'],
                'category' => $data['category'],
                'priority' => $data['priority'] ?? 'normal',
                'status' => 'open',
            ]);

            TicketMessage::query()->create([
                'ticket_id' => $ticket->id,
                'sender_id' => $user->id,
                'body' => $data['body'],
            ]);

            return $ticket->load('messages');
        });
    }

    /**
     * @return LengthAwarePaginator<Ticket>
     */
    public function tickets(User $user)
    {
        return Ticket::query()
            ->with(['messages' => fn ($query) => $query->latest()->limit(1)])
            ->when(! $user->hasAnyRole(['admin', 'staff']), fn ($query) => $query->where('user_id', $user->id))
            ->latest()
            ->paginate((int) config('api.pagination.default_per_page', 20));
    }

    public function assertTicketAccess(User $user, Ticket $ticket): void
    {
        if ($ticket->user_id !== $user->id
            && $ticket->assignee_id !== $user->id
            && ! $user->hasAnyRole(['admin', 'staff'])) {
            throw ApiException::forbidden();
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function addMessage(User $user, Ticket $ticket, array $data): TicketMessage
    {
        $this->assertTicketAccess($user, $ticket);

        if (($data['is_internal'] ?? false) && ! $user->hasAnyRole(['admin', 'staff'])) {
            throw ApiException::forbidden('Only staff may add internal notes.');
        }

        return TicketMessage::query()->create([
            'ticket_id' => $ticket->id,
            'sender_id' => $user->id,
            'body' => $data['body'],
            'attachment_id' => $data['attachment_id'] ?? null,
            'is_internal' => $data['is_internal'] ?? false,
        ]);
    }

    public function assignTicket(User $assigner, Ticket $ticket, int $assigneeId): Ticket
    {
        if (! $assigner->hasAnyRole(['admin', 'staff'])) {
            throw ApiException::forbidden();
        }

        $ticket->update([
            'assignee_id' => $assigneeId,
            'status' => 'pending',
        ]);

        return $ticket->fresh();
    }

    public function closeTicket(User $actor, Ticket $ticket): Ticket
    {
        $this->assertTicketAccess($actor, $ticket);

        $ticket->update(['status' => 'closed']);

        return $ticket->fresh();
    }

    public function openDispute(User $user, Consultation $consultation, string $reason): Dispute
    {
        if ($consultation->customer_id !== $user->id
            && $consultation->lawyerProfile?->user_id !== $user->id) {
            throw ApiException::forbidden();
        }

        if (Dispute::query()->where('consultation_id', $consultation->id)->exists()) {
            throw ApiException::conflict('A dispute already exists for this consultation.');
        }

        return DB::transaction(function () use ($user, $consultation, $reason): Dispute {
            $dispute = Dispute::query()->create([
                'public_id' => (string) Str::ulid(),
                'consultation_id' => $consultation->id,
                'opened_by' => $user->id,
                'reason' => $reason,
                'status' => 'open',
            ]);

            $consultation->update(['status' => 'disputed']);

            return $dispute;
        });
    }

    public function openDisputeForServiceOrder(User $user, ServiceOrder $serviceOrder, string $reason): Dispute
    {
        $writtenAdvice = $serviceOrder->writtenAdviceOrder;

        $isParticipant = $serviceOrder->customer_id === $user->id
            || $writtenAdvice?->lawyerProfile?->user_id === $user->id;

        if (! $isParticipant) {
            throw ApiException::forbidden();
        }

        if (Dispute::query()->where('service_order_id', $serviceOrder->id)->exists()) {
            throw ApiException::conflict('A dispute already exists for this service order.');
        }

        return DB::transaction(function () use ($user, $serviceOrder, $reason, $writtenAdvice): Dispute {
            $dispute = Dispute::query()->create([
                'public_id' => (string) Str::ulid(),
                'service_order_id' => $serviceOrder->id,
                'opened_by' => $user->id,
                'reason' => $reason,
                'status' => 'open',
            ]);

            if ($writtenAdvice !== null) {
                $writtenAdvice->update(['status' => 'disputed']);
            }

            return $dispute;
        });
    }

    public function resolveDispute(User $actor, Dispute $dispute, string $decision, array $resolution = []): Dispute
    {
        if (! $actor->hasAnyRole(['admin', 'staff'])) {
            throw ApiException::forbidden();
        }

        $dispute->update([
            'status' => $decision === 'resolve' ? 'resolved' : 'rejected',
            'resolution' => $resolution,
            'resolved_by' => $actor->id,
            'resolved_at' => now(),
        ]);

        if ($decision === 'resolve') {
            if ($dispute->consultation_id !== null) {
                $dispute->consultation?->update(['status' => 'completed']);
            } elseif ($dispute->service_order_id !== null) {
                $dispute->serviceOrder?->writtenAdviceOrder?->update(['status' => 'completed']);
            }
        }

        return $dispute->fresh();
    }

    public function assertDisputeAccess(User $user, Dispute $dispute): void
    {
        if (! $this->isDisputeParticipant($user, $dispute) && ! $user->hasAnyRole(['admin', 'staff', 'finance'])) {
            throw ApiException::forbidden();
        }
    }

    private function isDisputeParticipant(User $user, Dispute $dispute): bool
    {
        if ($dispute->consultation_id !== null) {
            $consultation = $dispute->consultation;

            return $consultation !== null
                && ($consultation->customer_id === $user->id
                    || $consultation->lawyerProfile?->user_id === $user->id);
        }

        $writtenAdvice = $dispute->serviceOrder?->writtenAdviceOrder;

        return $writtenAdvice !== null
            && ($writtenAdvice->customer_id === $user->id
                || $writtenAdvice->lawyerProfile?->user_id === $user->id);
    }
}
