<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class UploadWrittenAdviceDeliverableRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'file' => [
                'required',
                'file',
                'mimes:pdf,jpg,jpeg,png,webp',
                'max:'.(int) ceil(((int) config('document.max_bytes', 5242880)) / 1024),
            ],
            'note' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }
}
