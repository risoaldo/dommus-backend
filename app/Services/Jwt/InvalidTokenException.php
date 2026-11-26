<?php

namespace App\Services\Jwt;

use RuntimeException;

/**
 * JWT recusado. O motivo vai para o cabeçalho WWW-Authenticate (PLANO-JWT, seção 5.6), nunca para o usuário.
 */
class InvalidTokenException extends RuntimeException
{
    public function __construct(public readonly string $reason, ?\Throwable $previous = null)
    {
        parent::__construct("Token inválido: {$reason}", 0, $previous);
    }
}
