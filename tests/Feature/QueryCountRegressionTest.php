<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Consultation;
use App\Models\ConsultationMessage;
use App\Models\ConsultationType;
use App\Models\ExpertiseSubcategory;
use App\Models\LawyerProfile;
use App\Models\PendingEarning;
use App\Models\User;
use App\Services\PayoutService;
use Closure;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use ReflectionProperty;
use Tests\TestCase;

class QueryCountRegressionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        config(['payment.default_gateway' => 'manual']);
    }

    public function test_discovery_search_query_count_is_bounded_with_twenty_lawyers(): void
    {
        $this->createLawyer('Baseline Advocate');

        $baseline = $this->measureQueries(fn (): mixed => $this
            ->getJson('/api/v1/lawyers/search?per_page=20')
            ->assertOk()
            ->assertJsonPath('data.meta.total', 1));

        for ($index = 0; $index < 19; $index++) {
            $this->createLawyer(sprintf('Search Advocate %02d', $index));
        }

        $grown = $this->measureQueries(fn (): mixed => $this
            ->getJson('/api/v1/lawyers/search?per_page=20')
            ->assertOk()
            ->assertJsonPath('data.meta.total', 20));

        $this->assertLessThanOrEqual(10, $baseline, "Unexpected baseline query count: {$baseline}.");
        $this->assertLessThanOrEqual($baseline + 2, $grown, "Query count grew with 20 lawyers: {$baseline} -> {$grown}.");
    }

    public function test_price_quote_query_count_is_bounded_with_twenty_rules(): void
    {
        $customer = $this->userWithRoles(['customer']);
        $subcategory = ExpertiseSubcategory::query()->firstOrFail();
        $consultationTypeId = (int) ConsultationType::query()->where('code', 'video')->value('id');

        $baseline = $this->measureQueries(fn (): mixed => $this
            ->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/pricing/quote', [
                'consultation_type_code' => 'video',
                'subcategory_id' => $subcategory->id,
            ])
            ->assertOk());

        for ($index = 0; $index < 19; $index++) {
            DB::table('price_rules')->insert([
                'scope_type' => 'global',
                'scope_id' => null,
                'consultation_type_id' => $consultationTypeId,
                'duration_minutes' => 30,
                'amount_minor' => 100000 + $index,
                'currency' => 'INR',
                'effective_from' => now()->subDay(),
                'effective_to' => null,
                'is_active' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $grown = $this->measureQueries(fn (): mixed => $this
            ->actingAs($customer, 'sanctum')
            ->postJson('/api/v1/pricing/quote', [
                'consultation_type_code' => 'video',
                'subcategory_id' => $subcategory->id,
            ])
            ->assertOk());

        $this->assertLessThanOrEqual(15, $baseline, "Unexpected baseline query count: {$baseline}.");
        $this->assertLessThanOrEqual($baseline + 2, $grown, "Query count grew with 20 price rules: {$baseline} -> {$grown}.");
    }

    public function test_messages_query_count_is_bounded_with_twenty_messages(): void
    {
        [$customer, $consultation] = $this->createAppointment();

        $this->createMessages($consultation, $customer, 1);

        $baseline = $this->measureQueries(fn (): mixed => $this
            ->actingAs($customer, 'sanctum')
            ->getJson('/api/v1/consultations/'.$consultation->public_id.'/messages')
            ->assertOk()
            ->assertJsonPath('data.meta.total', 1));

        $this->createMessages($consultation, $customer, 19, 1);

        $grown = $this->measureQueries(fn (): mixed => $this
            ->actingAs($customer, 'sanctum')
            ->getJson('/api/v1/consultations/'.$consultation->public_id.'/messages')
            ->assertOk()
            ->assertJsonPath('data.meta.total', 20));

        $this->assertLessThanOrEqual(8, $baseline, "Unexpected baseline query count: {$baseline}.");
        $this->assertLessThanOrEqual($baseline + 2, $grown, "Query count grew with 20 messages: {$baseline} -> {$grown}.");
    }

    public function test_wallet_query_count_is_bounded_with_twenty_pending_earnings(): void
    {
        $lawyer = $this->userWithRoles(['lawyer']);
        $profile = $this->lawyerProfile($lawyer);
        app(PayoutService::class)->wallet($lawyer);

        $baseline = $this->measureQueries(fn (): mixed => $this
            ->actingAs($lawyer, 'sanctum')
            ->getJson('/api/v1/wallet')
            ->assertOk()
            ->assertJsonPath('success', true));

        $this->createPendingEarnings($profile, 20);

        $grown = $this->measureQueries(fn (): mixed => $this
            ->actingAs($lawyer, 'sanctum')
            ->getJson('/api/v1/wallet')
            ->assertOk()
            ->assertJsonPath('success', true));

        $this->assertLessThanOrEqual(20, $baseline, "Unexpected baseline query count: {$baseline}.");
        $this->assertLessThanOrEqual($baseline + 2, $grown, "Query count grew with 20 pending earnings: {$baseline} -> {$grown}.");
    }

    private function createLawyer(string $displayName): LawyerProfile
    {
        $user = $this->userWithRoles(['lawyer']);
        $profile = $this->lawyerProfile($user, ['display_name' => $displayName]);
        $this->onlinePresence($profile);
        $this->expertiseFor($profile);

        return $profile;
    }

    /**
     * @return array{0: User, 1: Consultation}
     */
    private function createAppointment(): array
    {
        $customer = $this->userWithRoles(['customer']);
        $lawyer = $this->userWithRoles(['lawyer']);
        $profile = $this->lawyerProfile($lawyer);
        $subcategory = $this->expertiseFor($profile);

        $response = $this->actingAs($customer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/consultations/appointments', [
                'lawyer_profile_id' => $profile->id,
                'consultation_type_code' => 'video',
                'subcategory_id' => $subcategory->id,
                'scheduled_at' => now()->addDay()->toIso8601String(),
            ])
            ->assertCreated();

        return [$customer, Consultation::query()->where('public_id', $response->json('data.public_id'))->firstOrFail()];
    }

    private function createMessages(Consultation $consultation, User $customer, int $count, int $offset = 0): void
    {
        $messages = [];

        for ($index = $offset; $index < $offset + $count; $index++) {
            $messages[] = [
                'consultation_id' => $consultation->id,
                'sender_type' => 'customer',
                'sender_user_id' => $customer->id,
                'body' => 'Message '.$index,
                'is_read' => false,
                'sent_at' => now()->subMinutes($index + 1),
            ];
        }

        ConsultationMessage::query()->insert($messages);
    }

    private function createPendingEarnings(LawyerProfile $profile, int $count): void
    {
        $earnings = [];

        for ($index = 0; $index < $count; $index++) {
            $earnings[] = [
                'lawyer_profile_id' => $profile->id,
                'consultation_id' => null,
                'currency' => 'INR',
                'gross_minor' => 1000,
                'commission_minor' => 100,
                'gateway_fee_minor' => 0,
                'tax_minor' => 0,
                'net_minor' => 900,
                'status' => 'pending',
                'available_at' => now()->subDay(),
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        PendingEarning::query()->insert($earnings);
    }

    private function measureQueries(Closure $callback): int
    {
        $connection = DB::connection();
        $loggingProperty = new ReflectionProperty(Connection::class, 'loggingQueries');
        $queryLogProperty = new ReflectionProperty(Connection::class, 'queryLog');
        $wasLogging = (bool) $loggingProperty->getValue($connection);
        $previousLog = $connection->getQueryLog();

        $connection->flushQueryLog();
        $connection->enableQueryLog();

        try {
            $callback();

            return count($connection->getQueryLog());
        } finally {
            $queryLogProperty->setValue($connection, $previousLog);

            if ($wasLogging) {
                $connection->enableQueryLog();
            } else {
                $connection->disableQueryLog();
            }
        }
    }
}
