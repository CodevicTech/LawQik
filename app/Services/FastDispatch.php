<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\ConsultationOffer;
use App\Models\LawyerPresence;
use App\Models\LawyerProfile;
use Exception;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;

class FastDispatch
{
    public static function enabled(): bool
    {
        return (bool) config('consultation.fast_dispatch');
    }

    public function mirrorPresence(LawyerProfile $profile, LawyerPresence $presence): void
    {
        if (! self::enabled()) {
            return;
        }

        try {
            $redis = Redis::connection();
            $online = 'dispatch:online:'.$profile->id;
            if ($presence->status !== 'online' || ! $presence->auto_assign_enabled || ! $profile->accepts_instant) {
                $redis->del($online);

                return;
            }
            $categories = $profile->expertise()->where('is_active', true)->pluck('subcategory_id');
            $languages = $profile->languages()->pluck('language_code');
            $ttl = (int) config('consultation.presence_ttl_seconds', 90);

            $redis->pipeline(function ($pipe) use ($profile, $online, $categories, $languages, $ttl): void {
                $pipe->setex($online, $ttl, '1');
                foreach ([$categories, $languages] as $index => $values) {
                    $kind = $index === 0 ? 'category' : 'language';
                    foreach ($values as $value) {
                        $key = "dispatch:$kind:$value";
                        $pipe->sadd($key, $profile->id);
                        $pipe->expire($key, 2 * $ttl);
                    }
                }
            });
        } catch (Exception $exception) {
            report($exception);
        }
    }

    /** @return list<int> */
    public function candidates(int $subcategoryId, ?string $language = null): array
    {
        if (! self::enabled()) {
            return [];
        }

        try {
            $redis = Redis::connection();
            $key = 'dispatch:category:'.$subcategoryId;
            $ids = $redis->srandmember($key, 120);
            if (! $ids) {
                return [];
            }
            $checks = $redis->pipeline(function ($pipe) use ($ids, $language): void {
                foreach ($ids as $id) {
                    $pipe->exists('dispatch:online:'.$id);
                    if ($language) {
                        $pipe->sismember('dispatch:language:'.$language, $id);
                    }
                }
            });
            $preferred = $other = [];
            foreach ($ids as $index => $id) {
                $offset = $index * ($language ? 2 : 1);
                if (! $checks[$offset]) {
                    continue;
                }
                if ($language && $checks[$offset + 1]) {
                    $preferred[] = (int) $id;
                } else {
                    $other[] = (int) $id;
                }
            }

            return array_slice([...$preferred, ...$other], 0, 60);
        } catch (Exception $exception) {
            report($exception);

            return [];
        }
    }

    public function mirrorOffer(ConsultationOffer $offer): void
    {
        $ttl = $offer->expires_at->getTimestamp() - now()->getTimestamp();
        if ($ttl <= 0) {
            return;
        }
        try {
            Redis::connection()->setex($this->offerKey($offer), $ttl, (string) $offer->lawyer_profile_id);
        } catch (Exception $exception) {
            report($exception);
        }
    }

    /** Returns false when another request is using the lease, null on fallback. */
    public function claim(ConsultationOffer $offer): string|false|null
    {
        if (! self::enabled()) {
            return null;
        }
        $token = (string) Str::uuid();
        try {
            $result = (int) Redis::connection()->eval(
                file_get_contents(resource_path('lua/claim-consultation.lua')),
                2, $this->offerKey($offer), $this->claimKey($offer),
                (string) $offer->lawyer_profile_id, $token,
            );

            return match ($result) {
                1 => $token,
                2 => false,
                default => null,
            };
        } catch (Exception $exception) {
            report($exception);

            return null;
        }
    }

    public function release(ConsultationOffer $offer, string $token): void
    {
        $this->deleteIfMatches($this->claimKey($offer), $token);
    }

    public function close(ConsultationOffer $offer): void
    {
        if (self::enabled()) {
            $this->deleteIfMatches($this->offerKey($offer), (string) $offer->lawyer_profile_id);
        }
    }

    private function deleteIfMatches(string $key, string $token): void
    {
        try {
            Redis::connection()->eval(
                file_get_contents(resource_path('lua/release-consultation.lua')), 1, $key, $token,
            );
        } catch (Exception $exception) {
            report($exception);
        }
    }

    private function offerKey(ConsultationOffer $offer): string
    {
        return 'dispatch:{consultation:'.$offer->consultation_id.'}:offer:'.$offer->id;
    }

    private function claimKey(ConsultationOffer $offer): string
    {
        return 'dispatch:{consultation:'.$offer->consultation_id.'}:claim';
    }
}
