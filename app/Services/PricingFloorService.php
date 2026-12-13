<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\SystemSetting;
use App\Models\User;

class PricingFloorService
{
    public const KEY = 'pricing.chat_min_amount_minor';

    public const DESCRIPTION = 'Minimum base chat consultation price accepted from administrators and lawyers, in paise.';

    public function minimumMinor(): int
    {
        $value = SystemSetting::query()->where('key', self::KEY)->value('value');

        if (is_array($value)) {
            $value = $value['value'] ?? null;
        }

        if ($value === null || $value === '') {
            $value = config('pricing.chat_min_amount_minor', 0);
        }

        return max(0, (int) $value);
    }

    public function assertAtLeast(int $amountMinor, string $field = 'amount_minor'): void
    {
        $minimum = $this->minimumMinor();

        if ($amountMinor < $minimum) {
            $label = $field === 'requested_amount_minor' ? 'requested price' : 'base price';

            throw ApiException::validation(
                'Chat price must be at least ₹'.number_format($minimum / 100, 2).'.',
                [$field => ['The '.$label.' must be at least '.$minimum.' minor units.']],
            );
        }
    }

    public function update(int $amountMinor, User $actor): int
    {
        $amountMinor = max(0, $amountMinor);

        app(AdminService::class)->updateSetting($actor, self::KEY, [
            'value' => $amountMinor,
            'description' => self::DESCRIPTION,
            'is_public' => false,
        ]);

        return $amountMinor;
    }
}
