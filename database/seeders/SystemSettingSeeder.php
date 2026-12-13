<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\SystemSetting;
use Illuminate\Database\Seeder;

class SystemSettingSeeder extends Seeder
{
    public function run(): void
    {
        /** @var array<string, mixed> $defaults */
        $defaults = [
            'assignment.lawyer_response_timeout_seconds' => (int) config(
                'consultation.assignment.lawyer_response_timeout_seconds',
                config('consultation.offer_ttl_seconds', 30),
            ),
            'assignment.customer_wait_timeout_seconds' => (int) config(
                'consultation.assignment.customer_wait_timeout_seconds',
                config('consultation.wait_decision_ttl_seconds', 45),
            ),
            'assignment.max_attempts' => (int) config(
                'consultation.assignment.max_attempts',
                config('consultation.max_offers_per_consultation', 5),
            ),
            'assignment.priority' => config('consultation.assignment.priority', config('consultation.scoring', [])),
            'assignment.auto_reassign_enabled' => (bool) config('consultation.assignment.auto_reassign_enabled', true),
            'assignment.refund_rules' => config('consultation.assignment.refund_rules', [
                'failed_assignment_refund_bps' => 10000,
                'fee_minor' => 0,
            ]),
            'assignment.manual_assignment_enabled' => (bool) config('consultation.assignment.manual_assignment_enabled', true),
            'ai.free_questions' => (int) config('ai.free_questions', 3),
            'ai.max_question_length' => (int) config('ai.max_question_length', 4000),
            'ai.daily_question_limit' => (int) config('ai.daily_question_limit', 20),
            'ai.followup_limit' => 2,
            'ai.provider' => (string) config('ai.provider', 'openai_compatible'),
            'ai.model' => (string) config('ai.model', 'gpt-4o-mini'),
        ];

        $descriptions = [
            'assignment.lawyer_response_timeout_seconds' => 'Seconds a lawyer has to respond to a consultation offer.',
            'assignment.customer_wait_timeout_seconds' => 'Seconds a customer has to decide on a wait request.',
            'assignment.max_attempts' => 'Maximum number of automatic assignment attempts per consultation.',
            'assignment.priority' => 'Priority boost for manually assigned consultations.',
            'assignment.auto_reassign_enabled' => 'Automatically search for another lawyer after a rejection or timeout.',
            'assignment.refund_rules' => 'Refund policy applied when automatic assignment fails.',
            'assignment.manual_assignment_enabled' => 'Allow administrators to assign or reassign consultations manually.',
            'ai.free_questions' => 'Number of free AI Lawyer questions available to every customer.',
            'ai.max_question_length' => 'Maximum number of characters accepted for an AI Lawyer question.',
            'ai.daily_question_limit' => 'Maximum AI Lawyer questions per customer per day.',
            'ai.followup_limit' => 'AI Lawyer follow-up questions allowed per conversation (2 or 3).',
            'ai.provider' => 'AI provider identifier; credentials remain environment secrets.',
            'ai.model' => 'AI model identifier used for legal-assistant answers.',
        ];

        foreach ($defaults as $key => $value) {
            SystemSetting::query()->updateOrCreate(
                ['key' => $key],
                [
                    'value' => $value,
                    'description' => $descriptions[$key],
                    'is_public' => false,
                ],
            );
        }
    }
}
