<?php

namespace App\Services\Jwt;

use App\Models\AuthSession;
use Firebase\JWT\JWT;
use Illuminate\Support\Str;

/**
 * Emite o token de acesso (PLANO-JWT, seção 3). Sem dados pessoais nas claims.
 */
class JwtIssuer
{
    public function __construct(private JwtKeys $keys) {}

    public function issue(AuthSession $session): string
    {
        $now = now()->getTimestamp();

        return JWT::encode([
            'iss' => config('jwt.issuer'),
            'aud' => config('jwt.audience'),
            'sub' => (string) $session->user_id,
            'sid' => $session->id,
            'jti' => (string) Str::ulid(),
            'iat' => $now,
            'nbf' => $now,
            'exp' => $now + $this->ttlSeconds(),
        ], $this->keys->currentSecret(), config('jwt.algorithm'), $this->keys->currentKeyId());
    }

    public function ttlSeconds(): int
    {
        return config('jwt.access_ttl') * 60;
    }
}
