<?php

namespace App\Services\Jwt;

use Firebase\JWT\ExpiredException;
use Firebase\JWT\JWT;
use Throwable;

/**
 * Valida o token de acesso (PLANO-JWT, seção 6, passos 2 a 5). O algoritmo vem da chave, nunca do token.
 */
class JwtDecoder
{
    public function __construct(private JwtKeys $keys) {}

    /**
     * @return array{sub: string, sid: string, jti: string, exp: int}
     *
     * @throws InvalidTokenException
     */
    public function decode(string $token): array
    {
        $previousLeeway = JWT::$leeway;
        $previousTimestamp = JWT::$timestamp;

        // Usa o relógio do Laravel, para o "travel" dos testes valer aqui também
        JWT::$leeway = config('jwt.leeway');
        JWT::$timestamp = now()->getTimestamp();

        try {
            $claims = (array) JWT::decode($token, $this->keys->verificationKeys());
        } catch (ExpiredException $e) {
            throw new InvalidTokenException('expired', $e);
        } catch (Throwable $e) {
            throw new InvalidTokenException('invalid', $e);
        } finally {
            JWT::$leeway = $previousLeeway;
            JWT::$timestamp = $previousTimestamp;
        }

        if (($claims['iss'] ?? null) !== config('jwt.issuer') || ($claims['aud'] ?? null) !== config('jwt.audience')) {
            throw new InvalidTokenException('invalid');
        }

        foreach (['sub', 'sid', 'jti', 'exp'] as $claim) {
            if (! isset($claims[$claim]) || $claims[$claim] === '') {
                throw new InvalidTokenException('invalid');
            }
        }

        return [
            'sub' => (string) $claims['sub'],
            'sid' => (string) $claims['sid'],
            'jti' => (string) $claims['jti'],
            'exp' => (int) $claims['exp'],
        ];
    }
}
