<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\PresenceTracker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * "Pessoas no site agora" (seção 10 e critérios da seção 15).
 */
class PresenceTest extends TestCase
{
    use RefreshDatabase;

    private const VISITOR_A = '6f1c2d3e-4b5a-4c6d-8e7f-a1b2c3d4e5f6';

    private const VISITOR_B = '0a9b8c7d-6e5f-4a3b-9c2d-1e0f9a8b7c6d';

    private function online(): int
    {
        return $this->actingAsJwt(User::factory()->admin()->create())
            ->getJson('/api/admin/presence')
            ->assertOk()
            ->json('online');
    }

    #[Test]
    public function the_same_visitor_counts_once_and_different_visitors_add_up(): void
    {
        $this->postJson('/api/presence', ['visitor_id' => self::VISITOR_A])->assertOk()->assertExactJson(['counted' => true]);
        $this->postJson('/api/presence', ['visitor_id' => self::VISITOR_A])->assertOk();
        $this->assertSame(1, $this->online());

        $this->withoutToken()->postJson('/api/presence', ['visitor_id' => self::VISITOR_B])->assertOk();
        $this->assertSame(2, $this->online());
    }

    #[Test]
    public function a_visitor_drops_out_after_the_window_and_comes_back_with_a_new_ping(): void
    {
        $this->postJson('/api/presence', ['visitor_id' => self::VISITOR_A]);

        $this->travel(91)->seconds();
        $this->assertSame(0, $this->online());

        $this->withoutToken()->postJson('/api/presence', ['visitor_id' => self::VISITOR_A]);
        $this->assertSame(1, $this->online());
    }

    #[Test]
    public function staff_and_bots_are_not_counted_but_advertisers_are(): void
    {
        $this->actingAsJwt(User::factory()->admin()->create())
            ->postJson('/api/presence', ['visitor_id' => self::VISITOR_A])
            ->assertOk()
            ->assertExactJson(['counted' => false]);

        $this->withoutToken()
            ->withHeader('User-Agent', 'WhatsApp/2.23.20.0')
            ->postJson('/api/presence', ['visitor_id' => self::VISITOR_B])
            ->assertExactJson(['counted' => false]);

        $this->assertSame(0, $this->online());

        $this->actingAsJwt(User::factory()->corretor()->create())
            ->withHeader('User-Agent', 'Mozilla/5.0')
            ->postJson('/api/presence', ['visitor_id' => self::VISITOR_B])
            ->assertExactJson(['counted' => true]);

        $this->assertSame(1, $this->online());
    }

    #[Test]
    public function invalid_token_is_treated_as_a_visitor(): void
    {
        $this->withToken('token-invalido')
            ->postJson('/api/presence', ['visitor_id' => self::VISITOR_A])
            ->assertOk()
            ->assertExactJson(['counted' => true]);
    }

    #[Test]
    public function visitor_id_is_required_and_validated(): void
    {
        $this->postJson('/api/presence', [])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Identificador de visitante inválido.');

        $this->postJson('/api/presence', ['visitor_id' => 'abc'])->assertUnprocessable();
        $this->postJson('/api/presence', ['visitor_id' => 'id com espaço e <tag>'])->assertUnprocessable();
    }

    #[Test]
    public function admin_presence_needs_login_and_admin_role(): void
    {
        $this->getJson('/api/admin/presence')->assertUnauthorized();

        $this->actingAsJwt(User::factory()->create())
            ->getJson('/api/admin/presence')
            ->assertForbidden();

        $this->actingAsJwt(User::factory()->admin()->create())
            ->getJson('/api/admin/presence')
            ->assertOk()
            ->assertJsonStructure(['online', 'window_seconds', 'checked_at'])
            ->assertJsonPath('online', 0)
            ->assertJsonPath('window_seconds', 90);
    }

    #[Test]
    public function presence_pings_do_not_use_up_the_general_api_limit(): void
    {
        for ($i = 0; $i < 70; $i++) {
            $this->postJson('/api/presence', ['visitor_id' => self::VISITOR_A])->assertOk();
        }

        $this->getJson('/api/properties')->assertOk();
    }

    #[Test]
    public function prune_removes_entries_older_than_one_hour(): void
    {
        $this->postJson('/api/presence', ['visitor_id' => self::VISITOR_A]);
        $this->travel(61)->minutes();
        $this->withoutToken()->postJson('/api/presence', ['visitor_id' => self::VISITOR_B]);

        $this->assertSame(1, app(PresenceTracker::class)->prune());
        $this->assertDatabaseCount('site_presence', 1);
    }
}
