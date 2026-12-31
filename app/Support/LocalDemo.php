<?php

namespace App\Support;

use App\Models\User;

final class LocalDemo
{
    public const CUSTOMER = 'demo@lawqik.com';

    public const LAWYER = 'lawyer@lawqik.com';

    public const ADMIN = 'admin@lawyqik.com';

    public static function enabled(): bool
    {
        return app()->environment('local')
            && config('database.default') === 'pgsql'
            && config('database.connections.pgsql.host') === '127.0.0.1'
            && config('database.connections.pgsql.database') === 'legal_advice_demo'
            && ! config('database.connections.pgsql.url');
    }

    public static function customer(User $user): bool
    {
        return self::enabled() && $user->email === self::CUSTOMER;
    }
}
