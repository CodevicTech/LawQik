<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Jobs\AssignConsultation;
use App\Jobs\DispatchNotification;
use App\Jobs\ProcessPaymentWebhook;
use App\Models\Consultation;
use App\Models\Notification;
use App\Models\Payment;
use App\Models\User;
use App\Models\WebhookEvent;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Queue\Events\UniqueJobSkipped;
use Illuminate\Queue\WorkerOptions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Mockery;
use Psr\Log\LoggerInterface;
use Tests\TestCase;

/**
 * Queue processing uses a dedicated PostgreSQL jobs table inside the
 * RefreshDatabase transaction, so the global phpunit.xml QUEUE_CONNECTION=sync
 * setting is not modified and no other suite data is touched.
 */
class QueueProcessingTest extends TestCase
{
    private const QUEUE_CONNECTION = 'qa-database';

    private const QUEUE_TABLE = 'qa_jobs';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        config(['payment.default_gateway' => 'manual']);

        config([
            'queue.default' => self::QUEUE_CONNECTION,
            'queue.connections.'.self::QUEUE_CONNECTION => [
                'driver' => 'database',
                'connection' => DB::connection()->getName(),
                'table' => self::QUEUE_TABLE,
                'queue' => 'default',
                'retry_after' => 90,
                'after_commit' => false,
            ],
            'queue.failed.driver' => 'null',
            'cache.default' => 'array',
        ]);

        Schema::create(self::QUEUE_TABLE, function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('queue')->index();
            $table->longText('payload');
            $table->unsignedTinyInteger('attempts');
            $table->unsignedInteger('reserved_at')->nullable();
            $table->unsignedInteger('available_at');
            $table->unsignedInteger('created_at');
        });

        app()->forgetInstance('queue.failed');
        Cache::store('array')->flush();
    }

    public function test_assign_consultation_burst_keeps_only_one_unique_job(): void
    {
        Event::fake([UniqueJobSkipped::class]);
        $consultation = $this->createAppointment()[1];

        for ($index = 0; $index < 5; $index++) {
            dispatch(new AssignConsultation($consultation->id));
        }

        $job = new AssignConsultation($consultation->id);

        $this->assertSame('App\\Jobs\\AssignConsultation:'.$consultation->id, $job->uniqueId());
        $this->assertSame(120, $job->uniqueFor);
        $this->assertSame(1, $this->pendingJobs());
        Event::assertDispatchedTimes(UniqueJobSkipped::class, 4);

        $this->assertSame(1, $this->drainQueue());
        $this->assertSame(0, $this->pendingJobs());
    }

    public function test_payment_webhook_burst_does_not_duplicate_ledger_side_effects(): void
    {
        [$customer, $consultation] = $this->createAppointment();

        $this->actingAs($customer, 'sanctum')
            ->withHeaders($this->idempotencyHeader())
            ->postJson('/api/v1/payments/orders', ['consultation_id' => $consultation->id])
            ->assertCreated();

        $payment = Payment::query()->where('consultation_id', $consultation->id)->firstOrFail();
        $eventId = 'evt_'.Str::lower(Str::ulid());
        $payload = [
            'provider_payment_id' => 'pay_manual_'.$payment->id,
            'provider_order_id' => $payment->provider_order_id,
            'amount_minor' => $payment->total_minor,
            'currency' => $payment->currency,
        ];

        dispatch(new ProcessPaymentWebhook('manual', $eventId, 'payment.captured', $payload));
        $this->assertSame(3, $this->drainQueue());
        $this->assertSame(0, $this->pendingJobs());

        $webhookEvents = WebhookEvent::query()->where('event_id', $eventId)->count();
        $ledgerEntries = DB::table('ledger_entries')->count();
        $notifications = Notification::query()->count();
        $paymentTransactions = DB::table('payment_transactions')->count();

        $this->assertSame(1, $webhookEvents);
        $this->assertSame('processed', WebhookEvent::query()->where('event_id', $eventId)->value('status'));
        $this->assertSame('captured', $payment->fresh()->status);
        $this->assertGreaterThan(0, $ledgerEntries);

        for ($index = 0; $index < 4; $index++) {
            dispatch(new ProcessPaymentWebhook('manual', $eventId, 'payment.captured', $payload));
        }

        $this->assertSame(4, $this->pendingJobs());
        $this->assertSame(4, $this->drainQueue());
        $this->assertSame(0, $this->pendingJobs());

        $this->assertSame($webhookEvents, WebhookEvent::query()->where('event_id', $eventId)->count());
        $this->assertSame($ledgerEntries, DB::table('ledger_entries')->count());
        $this->assertSame($notifications, Notification::query()->count());
        $this->assertSame($paymentTransactions, DB::table('payment_transactions')->count());
        $this->assertSame('captured', $payment->fresh()->status);
    }

    public function test_notification_burst_collapses_duplicate_dispatches_to_one_side_effect(): void
    {
        Event::fake([UniqueJobSkipped::class]);
        $logCount = 0;
        $logger = Mockery::mock(LoggerInterface::class);
        $logger->shouldReceive('info')->andReturnUsing(function () use (&$logCount): void {
            $logCount++;
        });
        Log::shouldReceive('channel')->with('single')->andReturn($logger);

        $user = $this->userWithRoles(['customer']);
        $notification = Notification::query()->create([
            'user_id' => $user->id,
            'channel' => 'in_app',
            'event_type' => 'consultation.accepted',
            'title' => 'Consultation accepted',
            'body' => 'A lawyer accepted your consultation.',
            'status' => 'queued',
        ]);

        $job = new DispatchNotification($notification->id);
        $this->assertSame('App\\Jobs\\DispatchNotification:'.$notification->id, $job->uniqueId());

        for ($index = 0; $index < 5; $index++) {
            dispatch(new DispatchNotification($notification->id));
        }

        $this->assertSame(1, $this->pendingJobs());
        Event::assertDispatchedTimes(UniqueJobSkipped::class, 4);
        $this->assertSame(1, $this->drainQueue());
        $this->assertSame(0, $this->pendingJobs());
        $this->assertSame(1, $logCount);
        $this->assertSame(1, Notification::query()->where('user_id', $user->id)->count());
        $this->assertSame('sent', $notification->fresh()->status);
        $this->assertNotNull($notification->fresh()->sent_at);

        $notification->update(['status' => 'read', 'read_at' => now()]);

        for ($index = 0; $index < 5; $index++) {
            dispatch(new DispatchNotification($notification->id));
        }

        $this->assertSame(1, $this->pendingJobs());
        Event::assertDispatchedTimes(UniqueJobSkipped::class, 8);
        $this->assertSame(1, $this->drainQueue());
        $this->assertSame(1, $logCount);
        $this->assertSame(1, Notification::query()->where('user_id', $user->id)->count());
        $this->assertSame('read', $notification->fresh()->status);

        $otherNotification = Notification::query()->create([
            'user_id' => $user->id,
            'channel' => 'in_app',
            'event_type' => 'payment.captured',
            'title' => 'Payment received',
            'body' => 'Your payment has been confirmed.',
            'status' => 'queued',
        ]);

        dispatch(new DispatchNotification($otherNotification->id));

        $this->assertSame(1, $this->pendingJobs());
        $this->assertSame(1, $this->drainQueue());
        $this->assertSame(2, $logCount);
        $this->assertSame(2, Notification::query()->where('user_id', $user->id)->count());
        $this->assertSame('sent', $otherNotification->fresh()->status);
    }

    public function test_jobs_declare_bounded_retry_configuration(): void
    {
        $assignment = new AssignConsultation(123);
        $webhook = new ProcessPaymentWebhook('manual', 'evt_123', 'payment.captured', []);
        $notification = new DispatchNotification(123);
        $workerOptions = new WorkerOptions(sleep: 0, maxTries: 1, force: true);

        $this->assertSame(3, $assignment->tries);
        $this->assertSame([10, 30, 60], $assignment->backoff);
        $this->assertSame(60, $assignment->timeout);
        $this->assertSame(120, $assignment->uniqueFor);
        $this->assertSame(5, $webhook->tries);
        $this->assertSame(30, $webhook->backoff);
        $this->assertSame(3, $notification->tries);
        $this->assertSame([10, 30, 60], $notification->backoff);
        $this->assertSame(60, $notification->timeout);
        $this->assertSame(120, $notification->uniqueFor);
        $this->assertSame(1, $workerOptions->maxTries);
        $this->assertSame(0, $this->pendingJobs());
    }

    private function pendingJobs(): int
    {
        return DB::connection()->table(self::QUEUE_TABLE)->count();
    }

    private function drainQueue(int $maxJobs = 30): int
    {
        $worker = $this->app->make('queue.worker');
        $options = new WorkerOptions(sleep: 0, maxTries: 1, force: true);
        $processed = 0;

        while ($processed < $maxJobs && $this->pendingJobs() > 0) {
            $worker->runNextJob(self::QUEUE_CONNECTION, 'default', $options);
            $processed++;
        }

        return $processed;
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
}
