<?php

namespace App\Services\Jwt;

use App\Models\AuthSession;

/**
 * Par entregue no login, no cadastro e no refresh.
 */
final readonly class IssuedTokens
{
    public function __construct(
        public AuthSession $session,
        public string $accessToken,
        public int $expiresIn,
        public string $refreshToken,
        public int $refreshExpiresIn,
    ) {}
}
