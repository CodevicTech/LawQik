<?php

declare(strict_types=1);

return [
    'broadcaster' => env('BROADCAST_CONNECTION', 'reverb'),
    'channels' => [
        'customer' => 'private-customer',
        'lawyer' => 'private-lawyer',
        'consultation' => 'private-consultation',
        'admin' => 'private-admin',
        'lawyer_presence' => 'presence-lawyers',
    ],
];
