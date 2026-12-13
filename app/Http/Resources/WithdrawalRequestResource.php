<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\WithdrawalRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin WithdrawalRequest */
class WithdrawalRequestResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'public_id' => $this->public_id,
            'lawyer_profile_id' => $this->lawyer_profile_id,
            'payout_account_id' => $this->payout_account_id,
            'amount_minor' => $this->amount_minor,
            'fee_minor' => $this->fee_minor,
            'net_minor' => $this->net_minor,
            'currency' => $this->currency,
            'status' => $this->status,
            'requested_at' => $this->requested_at,
            'reviewed_at' => $this->reviewed_at,
            'paid_at' => $this->paid_at,
            'provider_reference' => $this->provider_reference,
            'failure_reason' => $this->failure_reason,
        ];
    }
}
