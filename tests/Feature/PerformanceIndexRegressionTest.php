<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Deterministic PostgreSQL planner regression checks for the hot read paths.
 *
 * The test transaction disables sequential and plain index scans with SET LOCAL
 * so the planner cannot fall back to a primary-key scan on the tiny
 * RefreshDatabase fixtures. Bitmap index scans remain available, which lets the
 * named composite and trigram indexes be exercised deterministically. The
 * settings are restored in tearDown(); production settings are never changed.
 */
class PerformanceIndexRegressionTest extends TestCase
{
    private bool $usesPostgres = false;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'pgsql') {
            $this->markTestSkipped('EXPLAIN (FORMAT JSON) and pg_indexes require PostgreSQL.');
        }

        $this->usesPostgres = true;
        DB::statement('SET LOCAL enable_seqscan = off');
        DB::statement('SET LOCAL enable_indexscan = off');
        DB::statement('SET LOCAL enable_bitmapscan = on');
    }

    protected function tearDown(): void
    {
        if ($this->usesPostgres) {
            DB::statement('SET LOCAL enable_indexscan = on');
            DB::statement('SET LOCAL enable_seqscan = on');
        }

        parent::tearDown();
    }

    public function test_key_performance_indexes_exist(): void
    {
        $expectedIndexes = [
            ['lawyer_profiles', 'lawyer_instant_candidate_index'],
            ['lawyer_profiles', 'lawyer_practice_location_index'],
            ['lawyer_profiles', 'lawyer_profiles_display_name_trgm_index'],
            ['lawyer_profiles', 'lawyer_profiles_search_index'],
            ['expertise_subcategories', 'expertise_subcategories_name_trgm_index'],
            ['consultation_messages', 'message_consultation_index'],
            ['consultation_offers', 'offer_expiry_index'],
            ['payments', 'payment_consultation_index'],
            ['payments', 'payment_customer_index'],
            ['pending_earnings', 'pending_earnings_settlement_index'],
            ['ledger_entries', 'ledger_entries_ledger_account_id_created_at_desc_index'],
        ];

        foreach ($expectedIndexes as [$table, $index]) {
            $matches = DB::select(
                'SELECT indexname FROM pg_indexes WHERE schemaname = current_schema() AND tablename = ? AND indexname = ?',
                [$table, $index],
            );

            $this->assertCount(1, $matches, "Missing index {$index} on {$table}.");
        }
    }

    public function test_lawyer_search_filter_query_uses_the_approved_candidate_index(): void
    {
        $planJson = $this->explain(
            'SELECT id FROM lawyer_profiles WHERE verification_status = ? AND is_active = ? AND accepts_instant = ? ORDER BY average_rating DESC, id ASC LIMIT ?',
            ['approved', true, true, 20],
        );

        $this->assertPlanUsesIndex($planJson, 'lawyer_instant_candidate_index', 'lawyer_profiles');
    }

    public function test_lawyer_search_text_filter_uses_the_trigram_index(): void
    {
        $planJson = $this->explain(
            'SELECT id FROM lawyer_profiles WHERE display_name ILIKE ? ORDER BY id ASC LIMIT ?',
            ['%Advocate%', 20],
        );

        $this->assertPlanUsesIndex($planJson, 'lawyer_profiles_display_name_trgm_index', 'lawyer_profiles');
    }

    public function test_consultation_messages_query_uses_the_consultation_index(): void
    {
        $planJson = $this->explain(
            'SELECT id, body FROM consultation_messages WHERE consultation_id = ? ORDER BY sent_at DESC LIMIT ?',
            [1, 20],
        );

        $this->assertPlanUsesIndex($planJson, 'message_consultation_index', 'consultation_messages');
    }

    public function test_pending_earnings_query_uses_the_settlement_index(): void
    {
        $planJson = $this->explain(
            'SELECT SUM(net_minor) FROM pending_earnings WHERE lawyer_profile_id = ? AND status = ?',
            [1, 'pending'],
        );

        $this->assertPlanUsesIndex($planJson, 'pending_earnings_settlement_index', 'pending_earnings');
    }

    public function test_earnings_breakdown_join_uses_indexes_on_both_tables(): void
    {
        $planJson = $this->explain(
            'SELECT SUM(payments.total_minor) FROM payments INNER JOIN consultations ON consultations.id = payments.consultation_id WHERE consultations.lawyer_profile_id = ? AND payments.status IN (?, ?, ?, ?)',
            [1, 'captured', 'partially_refunded', 'refunded', 'chargeback'],
        );

        $this->assertPlanUsesOneOfIndexesOnTable($planJson, 'consultations', ['consultation_lawyer_schedule_index']);
        $this->assertPlanUsesOneOfIndexesOnTable($planJson, 'payments', ['payment_consultation_index', 'payment_status_index']);
    }

    /**
     * @param  array<int, mixed>  $bindings
     */
    private function explain(string $sql, array $bindings): string
    {
        $rows = DB::select('EXPLAIN (FORMAT JSON) '.$sql, $bindings);

        $this->assertNotEmpty($rows, 'EXPLAIN returned no plan.');

        $planJson = (string) ($rows[0]->{'QUERY PLAN'} ?? '');
        $this->assertNotSame('', $planJson, 'EXPLAIN returned an empty plan.');

        return $planJson;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function planNodes(string $planJson): array
    {
        /** @var array<int, array{Plan: array<string, mixed>}> $decoded */
        $decoded = json_decode($planJson, true, 512, JSON_THROW_ON_ERROR);

        return $this->flattenPlan($decoded[0]['Plan'] ?? []);
    }

    /**
     * @param  array<string, mixed>  $node
     * @return array<int, array<string, mixed>>
     */
    private function flattenPlan(array $node): array
    {
        $nodes = [$node];

        foreach (['Plans', 'InitPlan', 'Subplans'] as $key) {
            foreach ($node[$key] ?? [] as $child) {
                if (is_array($child)) {
                    $nodes = array_merge($nodes, $this->flattenPlan($child));
                }
            }
        }

        return $nodes;
    }

    /**
     * @param  array<int, array<string, mixed>>  $nodes
     */
    private function assertPlanUsesIndex(string $planJson, string $indexName, string $table): void
    {
        $nodes = $this->planNodes($planJson);

        $this->assertContains(
            $indexName,
            array_column($nodes, 'Index Name'),
            "Planner did not use {$indexName}: {$planJson}",
        );

        foreach ($nodes as $node) {
            if (($node['Relation Name'] ?? null) === $table) {
                $this->assertNotSame(
                    'Seq Scan',
                    $node['Node Type'] ?? null,
                    "Planner chose a sequential scan on {$table}: {$planJson}",
                );
            }
        }
    }

    /**
     * @param  array<int, string>  $indexNames
     */
    private function assertPlanUsesOneOfIndexesOnTable(string $planJson, string $table, array $indexNames): void
    {
        $nodes = $this->planNodes($planJson);
        $usedIndexes = array_values(array_intersect(array_column($nodes, 'Index Name'), $indexNames));

        $this->assertNotEmpty(
            $usedIndexes,
            'Planner did not use any of ['.implode(', ', $indexNames)."] on {$table}: {$planJson}",
        );

        foreach ($nodes as $node) {
            if (($node['Relation Name'] ?? null) === $table) {
                $this->assertNotSame(
                    'Seq Scan',
                    $node['Node Type'] ?? null,
                    "Planner chose a sequential scan on {$table}: {$planJson}",
                );
            }
        }
    }
}
