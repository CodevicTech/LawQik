<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | Chat consultation price floor
    |--------------------------------------------------------------------------
    |
    | Administrators can override this value from the admin pricing screen.
    | Database settings take precedence at runtime; this value is the fallback
    | until an administrator saves a floor.
    |
    */
    'chat_min_amount_minor' => (int) env('CHAT_MIN_AMOUNT_MINOR', 0),
];
