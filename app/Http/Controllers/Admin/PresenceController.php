<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\PresenceTracker;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\JsonResponse;

#[Group('Admin', 'Somente equipe Dommus com papel admin: `401` sem token, `403` para os demais.', weight: 8)]
class PresenceController extends Controller
{
    /**
     * Pessoas no site agora
     *
     * Visitantes que mandaram `POST /presence` nos últimos `window_seconds` segundos (seção 10).
     *
     * @response array{online: int, window_seconds: int, checked_at: string}
     */
    public function __invoke(PresenceTracker $tracker): JsonResponse
    {
        return response()->json([
            'online' => $tracker->onlineCount(),
            'window_seconds' => $tracker->windowSeconds(),
            'checked_at' => now()->toJSON(),
        ]);
    }
}
