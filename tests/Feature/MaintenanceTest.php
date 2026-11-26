<?php

namespace Tests\Feature;

use App\Models\Property;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class MaintenanceTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function create_admin_command_creates_an_active_admin_without_account_type(): void
    {
        $this->artisan('dommus:create-admin', ['--email' => 'Admin@Dommus.com', '--password' => 'segredo123'])
            ->assertSuccessful();

        $admin = User::where('email', 'admin@dommus.com')->sole();

        $this->assertTrue($admin->isAdmin());
        $this->assertNull($admin->account_type);
        $this->assertSame('equipe-dommus', $admin->username);

        $this->postJson('/api/login', ['email' => 'admin@dommus.com', 'password' => 'segredo123'])
            ->assertOk()
            ->assertJsonPath('user.is_admin', true);
    }

    #[Test]
    public function create_admin_command_rejects_short_passwords(): void
    {
        $this->artisan('dommus:create-admin', ['--email' => 'admin@dommus.com', '--password' => '123'])
            ->assertFailed();

        $this->assertDatabaseCount('users', 0);
    }

    #[Test]
    public function daily_tasks_prune_old_view_log_and_old_sessions(): void
    {
        $property = Property::factory()->create();
        DB::table('property_view_log')->insert([
            ['property_id' => $property->id, 'visitor_hash' => str_repeat('a', 64), 'viewed_at' => now()->subDays(3)],
            ['property_id' => $property->id, 'visitor_hash' => str_repeat('b', 64), 'viewed_at' => now()->subHour()],
        ]);

        $user = User::factory()->create();
        $expired = $this->openJwtSession($user)->session;
        $expired->forceFill(['expires_at' => now()->subDays(8)])->save();
        $revoked = $this->openJwtSession($user)->session;
        $revoked->forceFill(['revoked_at' => now()->subDays(8), 'revoked_reason' => 'logout'])->save();
        $recentlyRevoked = $this->openJwtSession($user)->session;
        $recentlyRevoked->revoke('logout');
        $active = $this->openJwtSession($user)->session;

        Artisan::call('schedule:test', ['--name' => 'prune-property-view-log']);
        Artisan::call('schedule:test', ['--name' => 'prune-auth-sessions']);

        $this->assertSame([str_repeat('b', 64)], DB::table('property_view_log')->pluck('visitor_hash')->all());
        $this->assertEqualsCanonicalizing([$recentlyRevoked->id, $active->id], $user->authSessions()->pluck('id')->all());
    }
}
