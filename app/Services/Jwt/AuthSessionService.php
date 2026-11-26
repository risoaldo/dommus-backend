<?php

namespace App\Services\Jwt;

use App\Models\AuthSession;
use App\Models\User;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Sessões e refresh tokens: criação, rotação, detecção de reuso e revogação (PLANO-JWT, seção 4).
 */
class AuthSessionService
{
    public const REFRESH_PREFIX = 'drt_';

    public function __construct(private JwtIssuer $issuer) {}

    public function start(User $user, Request $request, string $name = 'web'): IssuedTokens
    {
        $refresh = $this->newRefreshToken();

        $session = AuthSession::create([
            'user_id' => $user->id,
            'refresh_token_hash' => $this->hash($refresh),
            'name' => $name,
            'user_agent' => Str::limit((string) $request->userAgent(), 250, ''),
            'ip_hash' => $request->ip() === null ? null : hash('sha256', $request->ip().'|'.config('app.key')),
            'last_used_at' => now(),
            'expires_at' => $this->refreshExpiry(),
        ]);

        return $this->tokens($session, $refresh);
    }

    /**
     * Troca o refresh por um par novo. Refresh já trocado e reapresentado fora da janela = roubo: revoga a sessão.
     *
     * @throws AuthenticationException
     */
    public function refresh(string $refreshToken): IssuedTokens
    {
        $hash = $this->hash($refreshToken);

        // A revogação por reuso precisa ficar gravada: a exceção só é lançada depois do commit
        $result = DB::transaction(function () use ($hash): IssuedTokens|false {
            $session = AuthSession::where('refresh_token_hash', $hash)->lockForUpdate()->first();

            if ($session === null) {
                return $this->handleUnknownRefresh($hash);
            }

            if (! $session->isActive()) {
                return false;
            }

            $refresh = $this->newRefreshToken();

            $session->forceFill([
                'previous_refresh_token_hash' => $hash,
                'refresh_token_hash' => $this->hash($refresh),
                'last_used_at' => now(),
                'expires_at' => $this->refreshExpiry(),
            ])->save();

            Cache::put($this->graceKey($hash), ['session' => $session->id, 'refresh' => $refresh], config('jwt.refresh_grace_seconds'));

            return $this->tokens($session, $refresh);
        });

        if ($result === false) {
            throw new AuthenticationException;
        }

        return $result;
    }

    /**
     * Sessão ativa do JWT, conferindo que pertence ao "sub" do token.
     */
    public function findActive(string $sessionId, string $userId): ?AuthSession
    {
        return AuthSession::active()->whereKey($sessionId)->where('user_id', $userId)->first();
    }

    public function findByRefreshToken(string $refreshToken): ?AuthSession
    {
        return AuthSession::where('refresh_token_hash', $this->hash($refreshToken))->first();
    }

    public function revokeAll(User $user, string $reason): int
    {
        return AuthSession::where('user_id', $user->id)
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now(), 'revoked_reason' => $reason]);
    }

    public function refreshTtlSeconds(): int
    {
        return config('jwt.refresh_ttl_days') * 86400;
    }

    /**
     * Refresh que não é o atual de nenhuma sessão: desconhecido, ou já trocado (janela de abas ou roubo).
     */
    private function handleUnknownRefresh(string $hash): IssuedTokens|false
    {
        $session = AuthSession::where('previous_refresh_token_hash', $hash)->lockForUpdate()->first();

        if ($session === null) {
            return false;
        }

        // Abas que renovaram quase juntas: devolve o mesmo par novo em vez de derrubar a sessão
        $grace = Cache::get($this->graceKey($hash));

        if ($grace !== null && $grace['session'] === $session->id && $session->isActive()) {
            return $this->tokens($session, $grace['refresh']);
        }

        $session->revoke('reuse_detected');

        return false;
    }

    private function tokens(AuthSession $session, string $refresh): IssuedTokens
    {
        return new IssuedTokens(
            session: $session,
            accessToken: $this->issuer->issue($session),
            expiresIn: $this->issuer->ttlSeconds(),
            refreshToken: $refresh,
            refreshExpiresIn: $this->refreshTtlSeconds(),
        );
    }

    private function newRefreshToken(): string
    {
        return self::REFRESH_PREFIX.rtrim(strtr(base64_encode(random_bytes(48)), '+/', '-_'), '=');
    }

    private function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    private function refreshExpiry(): Carbon
    {
        return now()->addDays(config('jwt.refresh_ttl_days'));
    }

    private function graceKey(string $hash): string
    {
        return "jwt:refresh-grace:{$hash}";
    }
}
