<?php

namespace App\Http\Controllers;

use App\Http\Requests\PresenceRequest;
use App\Models\User;
use App\Services\PresenceTracker;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\JsonResponse;

#[Group('Sistema', '', weight: 9)]
class PresenceController extends Controller
{
    /**
     * Sinal de presença
     *
     * O front manda ao abrir qualquer página (menos o /admin) e a cada 30 s com a aba visível.
     * Alimenta o "pessoas no site agora" do admin. Não conta a equipe nem robôs (`counted: false`).
     *
     * @unauthenticated
     *
     * @response array{counted: bool}
     */
    public function __invoke(PresenceRequest $request, PresenceTracker $tracker): JsonResponse
    {
        /** @var User|null $user */
        $user = auth('jwt')->user();

        $counted = $tracker->ping(
            $user?->loadMissing('staffMember'),
            $request->string('visitor_id'),
            $request->userAgent(),
        );

        return response()->json(['counted' => $counted]);
    }
}
