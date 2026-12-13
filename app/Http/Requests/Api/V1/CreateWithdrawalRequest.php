<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class CreateWithdrawalRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'payout_account_id' => ['required', 'exists:payout_accounts,id'],
            'amount_minor' => ['required', 'integer', 'min:1'],
        ];
    }
}
