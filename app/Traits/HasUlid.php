<?php

declare(strict_types=1);

namespace App\Traits;

use Illuminate\Support\Str;

trait HasUlid
{
    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    protected static function bootHasUlid(): void
    {
        static::creating(function (self $model): void {
            if (! $model->getAttribute('public_id')) {
                $model->setAttribute('public_id', (string) Str::ulid());
            }
        });
    }
}
