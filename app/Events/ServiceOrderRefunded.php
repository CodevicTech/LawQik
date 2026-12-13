<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\ServiceOrder;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class ServiceOrderRefunded
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(public readonly ServiceOrder $serviceOrder) {}
}
