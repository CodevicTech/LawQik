<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\ConsultationPackage;
use App\Models\ConsultationType;
use Tests\TestCase;

class PublicCatalogExpansionTest extends TestCase
{
    public function test_public_endpoint_exposes_only_active_fixed_session_packages(): void
    {
        $this->seed();
        ConsultationPackage::query()->update(['is_active' => false]);
        $chat = ConsultationType::query()->where('code', 'chat')->firstOrFail();
        $video = ConsultationType::query()->where('code', 'video')->firstOrFail();

        ConsultationPackage::query()
            ->where('consultation_type_id', $chat->id)
            ->where('duration_minutes', 15)
            ->firstOrFail()
            ->update([
                'price_minor' => 9900,
                'followup_limit' => 2,
                'sort_order' => 2,
                'is_active' => true,
            ]);
        $featured = ConsultationPackage::query()
            ->where('consultation_type_id', $video->id)
            ->where('duration_minutes', 30)
            ->firstOrFail();
        $featured->update([
            'price_minor' => 19900,
            'followup_limit' => 3,
            'includes_written_summary' => true,
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $this->getJson('/api/v1/consultation-packages')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.public_id', $featured->public_id)
            ->assertJsonPath('data.0.type_code', 'video')
            ->assertJsonPath('data.0.duration_minutes', 30)
            ->assertJsonPath('data.0.price_minor', 19900)
            ->assertJsonPath('data.1.duration_minutes', 15);
    }
}
