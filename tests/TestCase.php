<?php

namespace Tests;

use App\Models\User;
use App\Services\Jwt\AuthSessionService;
use App\Services\Jwt\IssuedTokens;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Http\Request;

abstract class TestCase extends BaseTestCase
{
    /**
     * Abre uma sessão de verdade e manda o JWT nas próximas requisições (o guard é testado em todas as rotas).
     */
    protected function actingAsJwt(User $user): static
    {
        return $this->withToken($this->openJwtSession($user)->accessToken);
    }

    protected function openJwtSession(User $user): IssuedTokens
    {
        return app(AuthSessionService::class)->start($user, Request::create('/'));
    }
}
