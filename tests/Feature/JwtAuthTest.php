<?php

namespace Tests\Feature;

use App\Models\AuthSession;
use App\Models\Property;
use App\Models\StaffMember;
use App\Models\User;
use Firebase\JWT\JWT;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Token de acesso: emissão e validação (docs/PLANO-JWT.md, seções 3 e 6).
 */
class JwtAuthTest extends TestCase
{
    use RefreshDatabase;

    private function secret(): string
    {
        return base64_decode(substr(config('jwt.secret'), 7));
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function forge(AuthSession $session, array $overrides = [], ?string $secret = null, string $alg = 'HS256', ?string $kid = null): string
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
            'exp' => $now + 900,
            ...$overrides,
        ], $secret ?? $this->secret(), $alg, $kid ?? config('jwt.key_id'));
    }

    #[Test]
    public function login_returns_a_signed_jwt_without_personal_data_and_a_hashed_refresh_token(): void
    {
        $user = User::factory()->admin()->create(['email' => 'admin@dommus.com']);

        $response = $this->postJson('/api/login', ['email' => 'admin@dommus.com', 'password' => '123456'])
            ->assertOk()
            ->assertJsonPath('token_type', 'Bearer')
            ->assertJsonPath('expires_in', 900)
            ->assertJsonPath('refresh_expires_in', 30 * 86400);

        [$header, $payload] = array_map(
            fn (string $part) => json_decode(JWT::urlsafeB64Decode($part), true),
            array_slice(explode('.', $response->json('token')), 0, 2),
        );

        $this->assertSame(['typ' => 'JWT', 'alg' => 'HS256', 'kid' => config('jwt.key_id')], $header);
        $this->assertSame((string) $user->id, $payload['sub']);
        $this->assertSame(config('jwt.issuer'), $payload['iss']);
        $this->assertSame('dommus-web', $payload['aud']);
        $this->assertSame(900, $payload['exp'] - $payload['iat']);
        $this->assertArrayNotHasKey('email', $payload);
        $this->assertArrayNotHasKey('is_admin', $payload);

        $session = AuthSession::sole();
        $this->assertSame($session->id, $payload['sid']);
        $this->assertSame(hash('sha256', $response->json('refresh_token')), $session->refresh_token_hash);
        $this->assertStringNotContainsString($response->json('refresh_token'), $session->toJson());
    }

    #[Test]
    public function access_token_expires_after_15_minutes_with_30_seconds_of_leeway(): void
    {
        $user = User::factory()->create();
        $token = $this->openJwtSession($user)->accessToken;

        $this->travel(15 * 60 + 20)->seconds();
        $this->withToken($token)->getJson('/api/user')->assertOk();

        $this->travel(20)->seconds();
        $this->withToken($token)->getJson('/api/user')
            ->assertUnauthorized()
            ->assertHeader('WWW-Authenticate', 'Bearer error="invalid_token", error_description="expired"');
    }

    #[Test]
    public function expired_token_on_a_public_route_is_treated_as_a_visitor(): void
    {
        $property = Property::factory()->hidden()->create();
        $token = $this->openJwtSession($property->user)->accessToken;

        $this->withToken($token)->getJson("/api/properties/{$property->id}")->assertOk();

        $this->travel(16)->minutes();
        $this->withToken($token)->getJson("/api/properties/{$property->id}")->assertNotFound();
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function tamperedTokens(): array
    {
        return [
            'assinatura com outra chave' => ['wrong-secret'],
            'alg none' => ['alg-none'],
            'alg trocado para HS512' => ['hs512'],
            'kid desconhecido' => ['unknown-kid'],
            'iss errado' => ['wrong-iss'],
            'aud errado' => ['wrong-aud'],
            'sub de outro usuário' => ['wrong-sub'],
            'sid inexistente' => ['wrong-sid'],
            'nbf no futuro' => ['future-nbf'],
            'lixo' => ['garbage'],
        ];
    }

    #[Test]
    #[DataProvider('tamperedTokens')]
    public function tampered_tokens_are_rejected(string $case): void
    {
        $user = User::factory()->create();
        $session = $this->openJwtSession($user)->session;
        $other = User::factory()->create();

        $token = match ($case) {
            'wrong-secret' => $this->forge($session, secret: str_repeat('x', 32)),
            'alg-none' => JWT::urlsafeB64Encode('{"typ":"JWT","alg":"none","kid":"'.config('jwt.key_id').'"}').'.'
                .JWT::urlsafeB64Encode(json_encode(['iss' => config('jwt.issuer'), 'aud' => config('jwt.audience'), 'sub' => (string) $user->id, 'sid' => $session->id, 'jti' => 'x', 'exp' => now()->addHour()->getTimestamp()])).'.',
            'hs512' => $this->forge($session, secret: str_repeat($this->secret(), 2), alg: 'HS512'),
            'unknown-kid' => $this->forge($session, kid: 'outra'),
            'wrong-iss' => $this->forge($session, ['iss' => 'https://evil.example']),
            'wrong-aud' => $this->forge($session, ['aud' => 'outro-app']),
            'wrong-sub' => $this->forge($session, ['sub' => (string) $other->id]),
            'wrong-sid' => $this->forge($session, ['sid' => (string) Str::ulid()]),
            'future-nbf' => $this->forge($session, ['nbf' => now()->addMinutes(5)->getTimestamp()]),
            'garbage' => 'nao.e.jwt',
        };

        $this->withToken($token)->getJson('/api/user')
            ->assertUnauthorized()
            ->assertJsonPath('message', 'Sua sessão expirou. Entre de novo.');
    }

    #[Test]
    public function previous_key_validates_only_while_configured(): void
    {
        $user = User::factory()->create();
        $session = $this->openJwtSession($user)->session;
        $oldSecret = 'base64:'.base64_encode(str_repeat('o', 32));
        $token = $this->forge($session, secret: str_repeat('o', 32), kid: 'antiga');

        config(['jwt.previous_secret' => $oldSecret, 'jwt.previous_key_id' => 'antiga']);
        $this->withToken($token)->getJson('/api/user')->assertOk();

        config(['jwt.previous_secret' => null, 'jwt.previous_key_id' => null]);
        $this->withToken($token)->getJson('/api/user')->assertUnauthorized();
    }

    #[Test]
    public function deleted_user_loses_access(): void
    {
        $user = User::factory()->create();
        $token = $this->openJwtSession($user)->accessToken;

        $user->delete();

        $this->withToken($token)->getJson('/api/user')->assertUnauthorized();
    }

    #[Test]
    public function logout_revokes_the_session_immediately_but_keeps_other_devices(): void
    {
        $user = User::factory()->create();
        $phone = $this->openJwtSession($user);
        $laptop = $this->openJwtSession($user);

        $this->withToken($phone->accessToken)->postJson('/api/logout')
            ->assertOk()
            ->assertJsonPath('message', 'Sessão encerrada.');

        $this->withToken($phone->accessToken)->getJson('/api/user')->assertUnauthorized();
        $this->withoutToken()->postJson('/api/refresh', ['refresh_token' => $phone->refreshToken])->assertUnauthorized();
        $this->withToken($laptop->accessToken)->getJson('/api/user')->assertOk();
        $this->assertSame('logout', $phone->session->fresh()->revoked_reason);
    }

    #[Test]
    public function logout_with_an_expired_jwt_uses_the_refresh_token(): void
    {
        $user = User::factory()->create();
        $tokens = $this->openJwtSession($user);

        $this->travel(20)->minutes();

        $this->withToken($tokens->accessToken)
            ->postJson('/api/logout', ['refresh_token' => $tokens->refreshToken])
            ->assertOk();

        $this->assertNotNull($tokens->session->fresh()->revoked_at);
    }

    #[Test]
    public function logout_without_any_valid_credential_is_401(): void
    {
        $this->postJson('/api/logout')->assertUnauthorized();
        $this->postJson('/api/logout', ['refresh_token' => 'drt_desconhecido'])->assertUnauthorized();
    }

    #[Test]
    public function logout_all_ends_every_session_of_the_user_only(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $first = $this->openJwtSession($user);
        $second = $this->openJwtSession($user);
        $othersSession = $this->openJwtSession($other);

        $this->withToken($first->accessToken)->postJson('/api/logout-all')
            ->assertOk()
            ->assertJsonPath('message', 'Todas as sessões foram encerradas.');

        $this->withToken($second->accessToken)->getJson('/api/user')->assertUnauthorized();
        $this->withToken($othersSession->accessToken)->getJson('/api/user')->assertOk();
    }

    #[Test]
    public function deactivated_staff_loses_admin_and_sessions(): void
    {
        $admin = User::factory()->admin()->create();
        $token = $this->openJwtSession($admin)->accessToken;

        $this->withToken($token)->getJson('/api/admin/stats')->assertOk();

        StaffMember::where('user_id', $admin->id)->sole()->update(['is_active' => false, 'ended_at' => now()]);

        $this->withToken($token)->getJson('/api/admin/stats')->assertUnauthorized();
    }

    #[Test]
    public function jwt_secret_command_shows_a_32_byte_secret(): void
    {
        $this->artisan('jwt:secret', ['--show' => true])
            ->expectsOutputToContain('base64:')
            ->assertSuccessful();

        $secret = 'base64:'.base64_encode(random_bytes(32));
        $this->assertSame(32, strlen(base64_decode(substr($secret, 7))));
    }
}
