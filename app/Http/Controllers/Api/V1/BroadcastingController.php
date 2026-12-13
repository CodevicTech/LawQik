<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Broadcast;

class BroadcastingController extends Controller
{
    /**
     * @return array<string, mixed>
     */
    public function authorize(Request $request): array
    {
        Auth::shouldUse('sanctum');

        return Broadcast::auth($request);
    }
}
