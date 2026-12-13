<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\DocumentAnalysisResult;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin DocumentAnalysisResult */
class DocumentAnalysisResultResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'public_id' => $this->public_id,
            'classification' => $this->classification,
            'parties' => $this->parties,
            'dates' => $this->dates,
            'clauses' => $this->clauses,
            'provisions' => $this->provisions,
            'risks' => $this->risks,
            'missing_information' => $this->missing_information,
            'next_steps' => $this->next_steps,
            'language' => $this->language,
            'advocate_reviewed' => $this->advocate_reviewed,
            'advocate_reviewed_at' => $this->advocate_reviewed_at,
            'metadata' => $this->metadata,
            'created_at' => $this->created_at,
        ];
    }
}
