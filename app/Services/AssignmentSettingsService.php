<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\SystemSetting;
use Illuminate\Http\Request;

class AssignmentSettingsService
{
    /**
     * The request whose values are currently cached.
     */
    private ?Request $cachedRequest = null;

    /**
     * Values resolved for the current request only. A new request clears the
     * cache so admin changes take effect immediately and never leak across
     * requests.
     *
     * @var array<string, mixed>
     */
    private array $values = [];

    public function int(string $key, int $default): int
    {
        $value = $this->value($key, $default);

        if (is_int($value)) {
            return $value;
        }

        if (is_float($value)) {
            return (int) $value;
        }

        if (is_bool($value)) {
            return $value ? 1 : 0;
        }

        if (is_string($value) && is_numeric($value)) {
            return (int) $value;
        }

        return $default;
    }

    public function bool(string $key, bool $default): bool
    {
        $value = $this->value($key, $default);

        if (is_bool($value)) {
            return $value;
        }

        if (is_int($value)) {
            return $value === 1;
        }

        if (is_string($value)) {
            return filter_var($value, FILTER_VALIDATE_BOOLEAN);
        }

        return $default;
    }

    public function string(string $key, string $default): string
    {
        $value = $this->value($key, $default);

        return is_scalar($value) ? (string) $value : $default;
    }

    /**
     * @param  array<string, mixed>  $default
     * @return array<string, mixed>
     */
    public function json(string $key, array $default): array
    {
        $value = $this->value($key, $default);

        if (is_array($value)) {
            return $value;
        }

        if (is_string($value)) {
            $decoded = json_decode($value, true);

            if (is_array($decoded)) {
                return $decoded;
            }
        }

        return $default;
    }

    private function value(string $key, mixed $default): mixed
    {
        $this->resetCacheForNewRequest();

        if (array_key_exists($key, $this->values)) {
            return $this->values[$key];
        }

        $setting = SystemSetting::query()->where('key', $key)->first();
        $value = $setting?->value;

        if ($value === null || $value === '') {
            $value = config('consultation.'.$key);
        }

        if ($value === null) {
            $value = $this->configureFallback($key, $default);
        }

        return $this->values[$key] = $value;
    }

    private function resetCacheForNewRequest(): void
    {
        $request = request();

        if ($this->cachedRequest !== $request) {
            $this->cachedRequest = $request;
            $this->values = [];
        }
    }

    private function configureFallback(string $key, mixed $default): mixed
    {
        return match ($key) {
            'assignment.lawyer_response_timeout_seconds' => config('consultation.offer_ttl_seconds', $default),
            'assignment.customer_wait_timeout_seconds' => config('consultation.wait_decision_ttl_seconds', $default),
            'assignment.max_attempts' => config('consultation.max_offers_per_consultation', $default),
            'assignment.priority' => config('consultation.scoring', $default),
            default => $default,
        };
    }
}
