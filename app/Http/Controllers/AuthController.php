<?php

namespace App\Http\Controllers;

use App\Auth\JwtGuard;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\LogoutRequest;
use App\Http\Requests\RefreshTokenRequest;
use App\Http\Requests\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\Jwt\AuthSessionService;
use App\Services\Jwt\IssuedTokens;
use App\Services\UsernameGenerator;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

#[Group('Autenticação', 'Login com JWT: token de acesso de 15 min no cabeçalho Authorization: Bearer, renovado por POST /refresh.', weight: 1)]
class AuthController extends Controller
{
    public function __construct(private AuthSessionService $sessions) {}

    /**
     * Cadastrar anunciante
     *
     * Cria a conta e já abre uma sessão: devolve o usuário, o token de acesso (JWT) e o refresh token.
     * O `username` é gerado a partir do nome e nunca muda.
     * CRECI é obrigatório para `corretor` e `imobiliaria` e ignorado nos outros tipos. Campos como `is_admin` e `username` são ignorados.
     * Limite: 3 por minuto por IP.
     *
     * @unauthenticated
     *
     * @response 201 array{user: UserResource, token: string, token_type: 'Bearer', expires_in: int, refresh_token: string, refresh_expires_in: int}
     */
    public function register(RegisterRequest $request, UsernameGenerator $usernames): JsonResponse
    {
        $data = $request->validated();
        $needsCreci = in_array($data['account_type'], User::CRECI_ACCOUNT_TYPES, true);

        $user = DB::transaction(function () use ($data, $needsCreci, $usernames) {
            $username = $usernames->fromName($data['name']);

            $user = User::create([
                'name' => trim($data['name']),
                'email' => $data['email'],
                'password' => $data['password'],
                'phone' => $data['phone'],
                'account_type' => $data['account_type'],
                'creci' => $needsCreci ? $data['creci'] : null,
                'username' => $username ?? 'tmp-'.bin2hex(random_bytes(8)),
            ]);

            if ($username === null) {
                $user->update(['username' => "user-{$user->id}"]);
            }

            return $user;
        });

        return $this->tokenResponse($user, $this->sessions->start($user, $request), 201);
    }

    /**
     * Entrar
     *
     * Devolve o token de acesso (JWT, `expires_in` segundos) e o refresh token (`refresh_expires_in` segundos desde o último uso).
     * Senha errada ou e-mail inexistente devolvem `422` com "E-mail ou senha incorretos." (nunca `401`).
     * Conta suspensa pela equipe recebe `422` com o aviso de suspensão (só com a senha certa).
     * O `user.is_admin` indica a equipe Dommus. Limite: 5 tentativas por minuto por e-mail e IP.
     *
     * @unauthenticated
     *
     * @response array{user: UserResource, token: string, token_type: 'Bearer', expires_in: int, refresh_token: string, refresh_expires_in: int}
     */
    public function login(LoginRequest $request): JsonResponse
    {
        $user = User::where('email', mb_strtolower(trim($request->string('email'))))->first();

        // 422, nunca 401: o front trata 401 como sessão expirada (seção 8.2)
        if ($user === null || ! Hash::check($request->string('password'), $user->password)) {
            throw ValidationException::withMessages(['email' => ['E-mail ou senha incorretos.']]);
        }

        // Só depois da senha certa, para não revelar que o e-mail existe
        if ($user->isSuspended()) {
            throw ValidationException::withMessages(['email' => [User::SUSPENDED_MESSAGE]]);
        }

        return $this->tokenResponse($user, $this->sessions->start($user, $request));
    }

    /**
     * Renovar o token
     *
     * Troca o refresh token por um par novo (JWT + refresh). O refresh usado deixa de valer: guarde o novo.
     * Não exige o JWT, que pode já ter expirado. Reapresentar um refresh já trocado encerra a sessão inteira
     * (proteção contra roubo), exceto nos primeiros 10 segundos, quando devolve o mesmo par novo (abas simultâneas).
     * Limite: 30 por minuto por IP.
     *
     * @unauthenticated
     *
     * @response array{user: UserResource, token: string, token_type: 'Bearer', expires_in: int, refresh_token: string, refresh_expires_in: int}
     */
    public function refresh(RefreshTokenRequest $request): JsonResponse
    {
        $tokens = $this->sessions->refresh($request->validated('refresh_token'));
        $user = $tokens->session->user;

        if ($user === null || $user->isSuspended()) {
            throw new AuthenticationException;
        }

        return $this->tokenResponse($user, $tokens);
    }

    /**
     * Sair
     *
     * Encerra a sessão do token: o JWT e o refresh dela param de valer na hora. As sessões de outros dispositivos continuam.
     * Com o JWT já expirado, mande o `refresh_token` no corpo para encerrar a sessão mesmo assim.
     *
     * @unauthenticated
     *
     * @response array{message: string}
     */
    public function logout(LogoutRequest $request): JsonResponse
    {
        /** @var JwtGuard $guard */
        $guard = auth('jwt');
        $session = $guard->session();

        if ($session === null && filled($request->validated('refresh_token'))) {
            $session = $this->sessions->findByRefreshToken($request->validated('refresh_token'));
        }

        if ($session === null) {
            throw new AuthenticationException;
        }

        $session->revoke('logout');

        return response()->json(['message' => 'Sessão encerrada.']);
    }

    /**
     * Sair de todos os dispositivos
     *
     * Encerra todas as sessões do usuário, inclusive a atual.
     *
     * @response array{message: string}
     */
    public function logoutAll(Request $request): JsonResponse
    {
        $this->sessions->revokeAll($request->user(), 'logout_all');

        return response()->json(['message' => 'Todas as sessões foram encerradas.']);
    }

    private function tokenResponse(User $user, IssuedTokens $tokens, int $status = 200): JsonResponse
    {
        $user->load('staffMember');

        return response()->json([
            'user' => new UserResource($user),
            'token' => $tokens->accessToken,
            'token_type' => 'Bearer',
            'expires_in' => $tokens->expiresIn,
            'refresh_token' => $tokens->refreshToken,
            'refresh_expires_in' => $tokens->refreshExpiresIn,
        ], $status);
    }
}
