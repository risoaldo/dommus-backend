<?php

namespace App\Auth;

use App\Models\AuthSession;
use App\Models\User;
use App\Services\Jwt\AuthSessionService;
use App\Services\Jwt\InvalidTokenException;
use App\Services\Jwt\JwtDecoder;
use Illuminate\Auth\GuardHelpers;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Contracts\Auth\UserProvider;
use Illuminate\Http\Request;

/**
 * Guard "jwt" (PLANO-JWT, seção 6). Qualquer falha = sem usuário: rota logada vira 401, rota pública vira visitante.
 */
class JwtGuard implements Guard
{
    use GuardHelpers;

    /** Atributo da requisição com o motivo da recusa, para o cabeçalho WWW-Authenticate. */
    public const ERROR_ATTRIBUTE = 'jwt_error';

    private bool $resolved = false;

    private ?AuthSession $session = null;

    public function __construct(
        UserProvider $provider,
        private Request $request,
        private JwtDecoder $decoder,
        private AuthSessionService $sessions,
    ) {
        $this->provider = $provider;
    }

    public function user(): ?Authenticatable
    {
        if ($this->resolved) {
            return $this->user;
        }

        $this->resolved = true;
        $token = $this->request->bearerToken();

        if ($token === null || $token === '') {
            return null;
        }

        try {
            $claims = $this->decoder->decode($token);
        } catch (InvalidTokenException $e) {
            $this->request->attributes->set(self::ERROR_ATTRIBUTE, $e->reason);

            return null;
        }

        $session = $this->sessions->findActive($claims['sid'], $claims['sub']);
        $user = $session === null ? null : $this->provider->retrieveById($claims['sub']);

        // Conta suspensa perde o acesso na hora, mesmo com JWT ainda válido (seção 6.13)
        if ($user instanceof User && $user->isSuspended()) {
            $user = null;
        }

        if ($user === null) {
            $this->request->attributes->set(self::ERROR_ATTRIBUTE, 'revoked');

            return null;
        }

        $this->session = $session;

        return $this->user = $user;
    }

    /**
     * Sessão do JWT da requisição (usada no logout).
     */
    public function session(): ?AuthSession
    {
        $this->user();

        return $this->session;
    }

    /**
     * @param  array<string, mixed>  $credentials
     */
    public function validate(array $credentials = []): bool
    {
        return false;
    }

    public function setUser(Authenticatable $user): static
    {
        $this->user = $user;
        $this->resolved = true;

        return $this;
    }

    /**
     * Cada requisição resolve o usuário de novo (o guard sobrevive entre requisições nos testes e no Octane).
     */
    public function setRequest(Request $request): static
    {
        $this->request = $request;
        $this->user = null;
        $this->session = null;
        $this->resolved = false;

        return $this;
    }
}
