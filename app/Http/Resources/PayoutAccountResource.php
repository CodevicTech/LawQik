<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\PayoutAccount;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Crypt;

/** @mixin PayoutAccount */
class PayoutAccountResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'holder_name' => $this->holder_name,
            'bank_name' => $this->bank_name,
            'account_number_last4' => $this->when(
                $this->account_number_enc !== null,
                fn () => substr(Crypt::decryptString($this->account_number_enc), -4),
            ),
            'ifsc' => $this->ifsc,
            'upi_id' => $this->when(
                $this->upi_id_enc !== null,
                fn () => Crypt::decryptString($this->upi_id_enc),
            ),
            'bank_code' => $this->ifsc,
            'is_verified' => $this->is_verified, 'review_status' => $this->review_status ?? ($this->is_verified ? 'approved' : 'pending'),
            'is_default' => $this->is_default,
        ];
    }
}
