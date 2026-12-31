<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\Consultation;
use App\Models\LawyerAvailability;
use App\Models\LawyerAvailabilityOverride;
use App\Models\LawyerBusySlot;
use App\Models\LawyerPresence;
use App\Models\LawyerProfile;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

class AvailabilityService
{
    /**
     * @param  array<int, array<string, mixed>>  $slots
     */
    public function replaceSlots(LawyerProfile $profile, array $slots): void
    {
        DB::transaction(function () use ($profile, $slots): void {
            $ranges = [];
            foreach ($slots as $slot) {
                if (! ($slot['is_active'] ?? true)) {
                    continue;
                }
                $day = $slot['day_of_week'];
                foreach ($ranges[$day] ?? [] as $other) {
                    if ($slot['start_time'] < $other['end_time'] && $slot['end_time'] > $other['start_time']) {
                        throw ApiException::validation('These working hours overlap. Choose separate time ranges.');
                    }
                }
                $ranges[$day][] = $slot;
            }
            LawyerAvailability::query()->where('lawyer_profile_id', $profile->id)->delete();

            foreach ($slots as $slot) {
                LawyerAvailability::query()->create([
                    'lawyer_profile_id' => $profile->id,
                    'day_of_week' => $slot['day_of_week'],
                    'start_time' => $slot['start_time'],
                    'end_time' => $slot['end_time'],
                    'timezone' => $slot['timezone'] ?? 'UTC',
                    'is_active' => $slot['is_active'] ?? true,
                ]);
            }
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function addOverride(LawyerProfile $profile, array $data): LawyerAvailabilityOverride
    {
        return LawyerAvailabilityOverride::query()->create([
            'lawyer_profile_id' => $profile->id,
            'date' => $data['date'],
            'start_time' => $data['start_time'] ?? null,
            'end_time' => $data['end_time'] ?? null,
            'is_blocked' => $data['is_blocked'] ?? true,
            'reason' => $data['reason'] ?? null,
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updatePresence(LawyerProfile $profile, array $data): LawyerPresence
    {
        $presence = LawyerPresence::query()->firstOrCreate(
            ['lawyer_profile_id' => $profile->id],
            [
                'status' => 'offline',
                'current_load' => 0,
                'max_concurrent' => (int) config('consultation.max_concurrent_consultations', 3),
                'auto_assign_enabled' => true,
            ],
        );

        $maxConcurrent = $data['max_concurrent'] ?? $presence->max_concurrent;

        if (($data['status'] ?? null) === 'busy' && $presence->current_load >= $maxConcurrent) {
            throw ApiException::conflict('Current load already reaches the configured maximum.', 'PRESENCE_LOAD_FULL');
        }

        $presence->update([
            'status' => $data['status'],
            'max_concurrent' => $maxConcurrent,
            'auto_assign_enabled' => $data['auto_assign_enabled'] ?? $presence->auto_assign_enabled,
            'socket_id' => $data['socket_id'] ?? $presence->socket_id,
            'last_seen_at' => now(),
        ]);

        return $presence->fresh();
    }

    /**
     * A lawyer whose last heartbeat is older than the configured TTL is offline,
     * even if the stored status still says "online".
     */
    public static function isFresh(LawyerPresence $presence): bool
    {
        $lastSeenAt = $presence->last_seen_at;

        if ($lastSeenAt === null) {
            return false;
        }

        return $lastSeenAt->greaterThanOrEqualTo(
            now()->subSeconds((int) config('consultation.presence_ttl_seconds', 90)),
        );
    }

    public function addBusySlot(LawyerProfile $profile, string $from, string $to, string $reason = 'consultation', ?int $consultationId = null): LawyerBusySlot
    {
        return LawyerBusySlot::query()->create([
            'lawyer_profile_id' => $profile->id,
            'consultation_id' => $consultationId,
            'reason' => $reason,
            'during' => "tstzrange('{$from}', '{$to}', '[)')",
        ]);
    }

    /**
     * @return array<int, array<string, string>>
     */
    public function availableSlots(LawyerProfile $profile, string $date, int $durationMinutes = 30): array
    {
        $day = (int) Carbon::parse($date)->dayOfWeek;
        $override = LawyerAvailabilityOverride::query()
            ->where('lawyer_profile_id', $profile->id)
            ->where('date', $date)
            ->first();

        if ($override?->is_blocked) {
            return [];
        }

        $weekly = LawyerAvailability::query()
            ->where('lawyer_profile_id', $profile->id)
            ->where('day_of_week', $day)
            ->where('is_active', true)
            ->orderBy('start_time')
            ->get();

        $bookings = $this->appointmentsFor($profile->id)
            ->whereBetween('scheduled_at', [Carbon::parse($date)->subDay(), Carbon::parse($date)->addDays(2)])
            ->get(['scheduled_at', 'expected_duration_minutes']);
        $slots = [];
        foreach ($weekly as $availability) {
            if ($override !== null && $override->start_time !== null && $override->end_time !== null) {
                $windowStart = max((string) $availability->start_time, (string) $override->start_time);
                $windowEnd = min((string) $availability->end_time, (string) $override->end_time);
            } else {
                $windowStart = (string) $availability->start_time;
                $windowEnd = (string) $availability->end_time;
            }

            $cursor = Carbon::createFromFormat('Y-m-d H:i:s', $date.' '.$windowStart, $availability->timezone ?? 'UTC');
            $end = Carbon::createFromFormat('Y-m-d H:i:s', $date.' '.$windowEnd, $availability->timezone ?? 'UTC');

            while ($cursor->copy()->addMinutes($durationMinutes)->lessThanOrEqualTo($end)) {
                $slotStart = $cursor->copy();
                $slotEnd = $slotStart->copy()->addMinutes($durationMinutes);

                $occupied = $bookings->contains(fn ($booking) => $booking->scheduled_at->lt($slotEnd) && $booking->scheduled_at->copy()->addMinutes($booking->expected_duration_minutes)->gt($slotStart));
                if (! $occupied && $slotStart->isFuture() && ! $this->hasBusySlot($profile->id, $slotStart, $slotEnd)) {
                    $slots[] = [
                        'start' => $slotStart->toIso8601String(),
                        'end' => $slotEnd->toIso8601String(),
                    ];
                }

                $cursor->addMinutes(30);
            }
        }

        return $slots;
    }

    private function hasBusySlot(int $lawyerProfileId, CarbonInterface $start, CarbonInterface $end): bool
    {
        return LawyerBusySlot::query()
            ->where('lawyer_profile_id', $lawyerProfileId)
            ->whereRaw("during && tstzrange(?, ?, '[)')", [
                $start->toIso8601String(),
                $end->toIso8601String(),
            ])
            ->exists();
    }

    private function appointmentsFor(int $profileId): \Illuminate\Database\Eloquent\Builder
    {
        return Consultation::query()->where('mode', 'appointment')
            ->where(fn ($q) => $q->where('lawyer_profile_id', $profileId)
                ->orWhere(fn ($pending) => $pending->whereNull('lawyer_profile_id')
                    ->where('metadata->preferred_lawyer_profile_id', (string) $profileId)))
            ->whereNotIn('status', ['cancelled', 'completed', 'expired', 'refunded', 'assignment_failed']);
    }

    public function overlapsBooking(int $profileId, CarbonInterface $start, CarbonInterface $end, ?int $exceptId = null): bool
    {
        return $this->hasBusySlot($profileId, $start, $end) || $this->appointmentsFor($profileId)
            ->when($exceptId !== null, fn ($query) => $query->where('id', '!=', $exceptId))
            ->where('scheduled_at', '<', $end->toIso8601String())
            ->whereRaw("scheduled_at + expected_duration_minutes * interval '1 minute' > ?", [$start->toIso8601String()])
            ->exists();
    }

    public function canReceiveInstant(LawyerProfile $profile, ?string $mode = null, int $minutes = 15): bool
    {
        if (! $profile->accepts_instant || ! $profile->is_active || $profile->verification_status !== 'approved'
            || ! $profile->isOnline() || ! $profile->presence->auto_assign_enabled
            || $profile->presence->current_load >= $profile->presence->max_concurrent
            || ! $profile->instantModes() || ($mode && ! in_array($mode, $profile->instantModes(), true))) {
            return false;
        }
        $now = now()->toImmutable();
        $local = $now->setTimezone('Asia/Kolkata');
        if (LawyerAvailabilityOverride::where('lawyer_profile_id', $profile->id)
            ->where('date', $local->toDateString())->where('is_blocked', true)
            ->where(fn ($query) => $query->whereNull('start_time')
                ->orWhere(fn ($range) => $range->where('start_time', '<', $local->addMinutes($minutes)->format('H:i:s'))
                    ->where('end_time', '>', $local->format('H:i:s'))))->exists()) {
            return false;
        }

        return ! $this->overlapsBooking($profile->id, $now, $now->addMinutes($minutes));
    }

    public function isAvailable(LawyerProfile $profile, CarbonInterface $at, int $durationMinutes = 1): bool
    {
        $slots = LawyerAvailability::query()->where('lawyer_profile_id', $profile->id)
            ->where('is_active', true)->get();

        return $slots->contains(function (LawyerAvailability $slot) use ($profile, $at, $durationMinutes): bool {
            $local = $at->copy()->setTimezone($slot->timezone ?? 'UTC');
            $end = $local->copy()->addMinutes($durationMinutes);
            if ($local->dayOfWeek !== (int) $slot->day_of_week || ! $local->isSameDay($end)) {
                return false;
            }

            $override = LawyerAvailabilityOverride::query()->where('lawyer_profile_id', $profile->id)
                ->where('date', $local->toDateString())->first();
            if ($override?->is_blocked) {
                return false;
            }

            $startTime = max($slot->start_time, $override?->start_time ?? $slot->start_time);
            $endTime = min($slot->end_time, $override?->end_time ?? $slot->end_time);

            return $local->format('H:i:s') >= $startTime && $end->format('H:i:s') <= $endTime;
        });
    }
}
