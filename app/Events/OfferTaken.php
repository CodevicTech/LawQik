<?php

declare(strict_types=1);

namespace App\Events;

class OfferTaken extends OfferReceived
{
    public function broadcastAs(): string
    {
        return 'OfferTaken';
    }
}
