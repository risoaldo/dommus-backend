<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Refresh token: rotação, validade deslizante e detecção de reuso (docs/PLANO-JWT.md, seção 4).
 */
class RefreshTokenTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function refresh_rotates_both_tokens_and_returns_the_user(): void
    {
        $user = User::factory()->create();
        $tokens = $this->openJwtSession($user);

        $response = $this->postJson('/api/refresh', ['refresh_token' => $tokens->refreshToken])
            ->assertOk()
            ->assertJsonPath('user.id', $user->id)
            ->assertJsonPath('token_type', 'Bearer')
            ->assertJsonPath('expires_in', 900);

        $this->assertNotSame($tokens->refreshToken, $response->json('refresh_token'));
        $this->assertStringStartsWith('drt_', $response->json('refresh_token'));
        $this->withToken($response->json('token'))->getJson('/api/user')->assertOk();
    }

    #[Test]
    public function an_expired_access_token_can_be_renewed(): void
    {
        $user = User::factory()->create();
        $tokens = $this->openJwtSession($user);

        $this->travel(2)->hours();
        $this->withToken($tokens->accessToken)->getJson('/api/user')->assertUnauthorized();

        $fresh = $this->withoutToken()->postJson('/api/refresh', ['refresh_token' => $tokens->refreshToken])->assertOk()->json('token');
        $this->withToken($fresh)->getJson('/api/user')->assertOk();
    }

    #[Test]
    public function refresh_expires_after_30_days_without_use(): void
    {
        $tokens = $this->openJwtSession(User::factory()->create());

        $this->travel(31)->days();

        $this->postJson('/api/refresh', ['refresh_token' => $tokens->refreshToken])
            ->assertUnauthorized()
            ->assertJsonPath('message', 'Sua sessão expirou. Entre de novo.');
    }

    #[Test]
    public function using_the_refresh_keeps_the_session_alive_beyond_30_days(): void
    {
        $refresh = $this->openJwtSession(User::factory()->create())->refreshToken;

        foreach ([20, 20, 20] as $days) {
            $this->travel($days)->days();
            $refresh = $this->postJson('/api/refresh', ['refresh_token' => $refresh])->assertOk()->json('refresh_token');
        }
    }

    #[Test]
    public function reusing_an_old_refresh_revokes_the_whole_session(): void
    {
        $tokens = $this->openJwtSession(User::factory()->create());
        $newer = $this->postJson('/api/refresh', ['refresh_token' => $tokens->refreshToken])->assertOk()->json();

        $this->travel(11)->seconds();

        $this->postJson('/api/refresh', ['refresh_token' => $tokens->refreshToken])->assertUnauthorized();

        $this->assertSame('reuse_detected', $tokens->session->fresh()->revoked_reason);
        $this->postJson('/api/refresh', ['refresh_token' => $newer['refresh_token']])->assertUnauthorized();
        $this->withToken($newer['token'])->getJson('/api/user')->assertUnauthorized();
    }

    #[Test]
    public function reuse_within_the_grace_window_returns_the_same_new_pair(): void
    {
        $tokens = $this->openJwtSession(User::factory()->create());
        $first = $this->postJson('/api/refresh', ['refresh_token' => $tokens->refreshToken])->assertOk()->json('refresh_token');

        $this->travel(5)->seconds();

        $second = $this->postJson('/api/refresh', ['refresh_token' => $tokens->refreshToken])->assertOk()->json('refresh_token');

        $this->assertSame($first, $second);
        $this->assertNull($tokens->session->fresh()->revoked_at);
        $this->postJson('/api/refresh', ['refresh_token' => $first])->assertOk();
    }

    #[Test]
    public function malformed_or_unknown_refresh_tokens_are_refused(): void
    {
        $this->postJson('/api/refresh', [])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Sessão inválida. Entre de novo.');

        $this->postJson('/api/refresh', ['refresh_token' => 'abc'])->assertUnprocessable();
        $this->postJson('/api/refresh', ['refresh_token' => 'drt_naoexiste'])->assertUnauthorized();
    }

    #[Test]
    public function refresh_is_throttled_at_30_per_minute(): void
    {
        foreach (range(1, 30) as $attempt) {
            $this->postJson('/api/refresh', ['refresh_token' => 'drt_naoexiste'])->assertUnauthorized();
        }

        $this->postJson('/api/refresh', ['refresh_token' => 'drt_naoexiste'])->assertTooManyRequests();
    }
}
