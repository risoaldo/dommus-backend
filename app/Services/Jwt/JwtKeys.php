<?php

namespace App\Services\Jwt;

use Firebase\JWT\Key;
use RuntimeException;

/**
 * Chave atual (assina e valida) e anterior (só valida, durante a troca) (PLANO-JWT, seção 7.2).
 */
class JwtKeys
{
    private const MIN_SECRET_BYTES = 32;

    public function currentKeyId(): string
    {
        return (string) config('jwt.key_id');
    }

    public function currentSecret(): string
    {
        return $this->decode(config('jwt.secret'), 'JWT_SECRET');
    }

    /**
     * @return array<string, Key>
     */
    public function verificationKeys(): array
    {
        $algorithm = config('jwt.algorithm');
        $keys = [$this->currentKeyId() => new Key($this->currentSecret(), $algorithm)];

        $previousId = config('jwt.previous_key_id');
        $previousSecret = config('jwt.previous_secret');

        if (filled($previousId) && filled($previousSecret) && $previousId !== $this->currentKeyId()) {
            $keys[(string) $previousId] = new Key($this->decode($previousSecret, 'JWT_PREVIOUS_SECRET'), $algorithm);
        }

        return $keys;
    }

    private function decode(?string $value, string $name): string
    {
        if (blank($value)) {
            throw new RuntimeException("{$name} não configurado. Rode php artisan jwt:secret.");
        }

        $secret = str_starts_with($value, 'base64:') ? base64_decode(substr($value, 7), true) : $value;

        if ($secret === false || strlen($secret) < self::MIN_SECRET_BYTES) {
            throw new RuntimeException("{$name} precisa ter pelo menos 32 bytes.");
        }

        return $secret;
    }
}
