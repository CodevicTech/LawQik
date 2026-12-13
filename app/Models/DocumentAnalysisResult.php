<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\HasUlid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DocumentAnalysisResult extends Model
{
    use HasFactory;
    use HasUlid;

    protected $table = 'document_analysis_results';

    protected $fillable = [
        'public_id',
        'order_id',
        'classification',
        'parties',
        'dates',
        'clauses',
        'provisions',
        'risks',
        'missing_information',
        'next_steps',
        'language',
        'extracted_text_path',
        'advocate_reviewed',
        'advocate_reviewed_by',
        'advocate_reviewed_at',
        'metadata',
    ];

    protected $casts = [
        'parties' => 'array',
        'dates' => 'array',
        'clauses' => 'array',
        'provisions' => 'array',
        'risks' => 'array',
        'missing_information' => 'array',
        'next_steps' => 'array',
        'advocate_reviewed' => 'boolean',
        'advocate_reviewed_at' => 'immutable_datetime',
        'metadata' => 'array',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(DocumentAnalysisOrder::class, 'order_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'advocate_reviewed_by');
    }
}
