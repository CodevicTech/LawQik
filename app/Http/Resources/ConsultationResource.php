<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Consultation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Consultation */
class ConsultationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'public_id' => $this->public_id,
            'customer_id' => $this->customer_id,
            'lawyer_profile_id' => $this->lawyer_profile_id,
            'consultation_type_id' => $this->consultation_type_id,
            'category_id' => $this->category_id,
            'subcategory_id' => $this->subcategory_id,
            'client_can_upload' => $this->resource->clientCanUpload(),
            'document_support' => str_starts_with((string) data_get($this->metadata, 'notes'), 'Legal Document Support · '),
            'free_chat' => (bool) data_get($this->metadata, 'free_chat'),
            'lawyer_declined' => $this->status === 'awaiting_assignment' && data_get($this->metadata, 'declined', false),
            'draft_pages' => data_get($this->metadata, 'draft_pages'),
            'document_pages' => data_get($this->metadata, 'document_pages'),
            'service_title' => data_get($this->price_snapshot, 'rules.custom_service.title')
                ?? data_get($this->price_snapshot, 'rules.document_review.type'),
            'is_service_order' => data_get($this->metadata, 'custom_service_id') !== null
                || data_get($this->price_snapshot, 'rules.document_review') !== null
                || str_starts_with((string) data_get($this->metadata, 'notes'), 'Legal Document Support · ')
                || str_starts_with((string) data_get($this->metadata, 'notes'), 'Document review for '),
            'mode' => $this->mode,
            'status' => $this->status,
            'scheduled_at' => $this->scheduled_at,
            'accepted_at' => $this->accepted_at,
            'written_summary' => data_get($this->metadata, 'written_summary'),
            'delivered_at' => data_get($this->metadata, 'delivered_at'),
            'requested_documents' => data_get($this->metadata, 'requested_documents'),
            'manual_assignment' => $this->resource->requiresAdminAssignment(),
            'review_due_at' => $this->resource->requiresAdminAssignment() ? null : $this->accepted_at?->addDay(),
            'callback_requested_at' => data_get($this->metadata, 'callback_requested_at'),
            'business_callback_pending' => (bool) data_get($this->metadata, 'business_callback_pending'),
            'business_callback_due_at' => data_get($this->metadata, 'business_callback_due_at'),
            'missed_at' => data_get($this->metadata, 'missed_at'),
            'started_at' => $this->started_at,
            'ended_at' => $this->ended_at,
            'expires_at' => $this->expires_at,
            'expected_duration_minutes' => $this->expected_duration_minutes,
            'billed_minutes' => $this->billed_minutes,
            'total_minor' => $this->total_minor,
            'tax_minor' => $this->tax_minor,
            'platform_commission_minor' => $this->platform_commission_minor,
            'lawyer_payout_minor' => $this->lawyer_payout_minor,
            'currency' => $this->currency,
            'cancellation_reason' => $this->cancellation_reason,
            'customer' => new UserResource($this->whenLoaded('customer')),
            'lawyer' => new LawyerProfileResource($this->whenLoaded('lawyerProfile')),
            'type' => $this->whenLoaded('consultationType', fn () => [
                'id' => $this->consultationType->id,
                'code' => $this->consultationType->code,
                'name' => $this->consultationType->name,
            ]),
            'subcategory' => $this->whenLoaded('subcategory', fn () => [
                'id' => $this->subcategory->id,
                'name' => $this->subcategory->name,
            ]),
            'offers' => ConsultationOfferResource::collection($this->whenLoaded('offers')),
        ];
    }
}
