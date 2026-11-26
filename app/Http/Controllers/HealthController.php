<?php

namespace App\Http\Controllers;

use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\JsonResponse;

#[Group('Sistema', '', weight: 9)]
class HealthController extends Controller
{
    /**
     * Status da API
     *
     * @unauthenticated
     */
    public function __invoke(): JsonResponse
    {
        return response()->json(['ok' => true]);
    }
}
