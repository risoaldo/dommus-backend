<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\Property;
use App\Models\PropertyImage;
use App\Models\StaffMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AdminTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function admin_routes_need_login_and_admin_role(): void
    {
        $this->getJson('/api/admin/stats')->assertUnauthorized();

        $this->actingAsJwt(User::factory()->create())
            ->getJson('/api/admin/stats')
            ->assertForbidden()
            ->assertJsonPath('message', 'Você não tem permissão para isso.');

        $inactive = User::factory()->create(['account_type' => null]);
        StaffMember::factory()->inactive()->for($inactive)->create();

        $this->actingAsJwt($inactive)->getJson('/api/admin/stats')->assertForbidden();
    }

    #[Test]
    public function stats_exclude_staff_and_always_include_every_account_type(): void
    {
        $admin = User::factory()->admin()->create();
        User::factory()->corretor()->create();
        User::factory()->create(['account_type' => null]);
        Property::factory()->pending()->create();
        Property::factory()->mcmv()->create();
        Lead::factory()->create(['is_mcmv' => true]);

        $this->actingAsJwt($admin)
            ->getJson('/api/admin/stats')
            ->assertOk()
            ->assertJsonPath('users.by_type', ['corretor' => 1, 'imobiliaria' => 0, 'construtora' => 3, 'particular' => 0, 'none' => 1])
            ->assertJsonPath('users.total', 5)
            ->assertJsonPath('properties.total', 3)
            ->assertJsonPath('properties.pending', 1)
            ->assertJsonPath('properties.published', 2)
            ->assertJsonPath('properties.mcmv', 1)
            ->assertJsonPath('leads.total', 1)
            ->assertJsonPath('leads.mcmv', 1)
            ->assertJsonPath('leads.new', 1);
    }

    #[Test]
    public function users_list_has_counts_and_no_staff(): void
    {
        $admin = User::factory()->admin()->create();
        $property = Property::factory()->pending()->create();
        Lead::factory()->for(Property::factory()->for($property->user))->create();

        $this->actingAsJwt($admin)
            ->getJson('/api/admin/users')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', $property->user_id)
            ->assertJsonPath('0.email', $property->user->email)
            ->assertJsonPath('0.properties_count', 2)
            ->assertJsonPath('0.pending_count', 1)
            ->assertJsonPath('0.leads_count', 1);
    }

    #[Test]
    public function pending_queue_is_oldest_first_with_full_user(): void
    {
        $admin = User::factory()->admin()->create();
        $newer = Property::factory()->pending()->create(['updated_at' => now()]);
        $older = Property::factory()->pending()->create(['updated_at' => now()->subDay()]);
        Property::factory()->create();

        $this->actingAsJwt($admin)
            ->getJson('/api/admin/properties?moderation_status=pending')
            ->assertOk()
            ->assertJsonCount(2)
            ->assertJsonPath('0.id', $older->id)
            ->assertJsonPath('1.id', $newer->id)
            ->assertJsonPath('0.user.email', $older->user->email);
    }

    #[Test]
    public function approve_and_reject_record_the_moderator(): void
    {
        $admin = User::factory()->admin()->create();
        $property = Property::factory()->pending()->has(PropertyImage::factory()->count(3), 'images')->create();

        $this->actingAsJwt($admin)
            ->postJson("/api/admin/properties/{$property->id}/reject", ['reason' => 'curto'])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Explique o motivo da reprovação (mínimo de 10 caracteres).');

        $this->actingAsJwt($admin)
            ->postJson("/api/admin/properties/{$property->id}/approve")
            ->assertOk()
            ->assertJsonPath('moderation_status', 'approved')
            ->assertJsonPath('moderation_reason', null);

        $this->assertSame($admin->id, $property->fresh()->moderated_by);
        $this->assertNotNull($property->fresh()->moderated_at);
    }

    #[Test]
    public function property_below_the_photo_minimum_cannot_be_approved(): void
    {
        $admin = User::factory()->admin()->create();
        $property = Property::factory()->pending()->has(PropertyImage::factory()->count(2), 'images')->create();

        $this->actingAsJwt($admin)
            ->postJson("/api/admin/properties/{$property->id}/approve")
            ->assertUnprocessable()
            ->assertJsonPath('message', 'O anúncio precisa de pelo menos 3 fotos para ser aprovado. Reprove pedindo mais fotos.');

        $this->assertSame('pending', $property->fresh()->moderation_status);
    }

    #[Test]
    public function staff_without_properties_has_no_public_profile(): void
    {
        $admin = User::factory()->admin()->create(['username' => 'equipe-dommus']);
        $advertiser = User::factory()->create(['username' => 'ana']);
        Property::factory()->for($advertiser)->create();
        Property::factory()->for($advertiser)->pending()->create();

        $this->getJson('/api/profiles/equipe-dommus')->assertNotFound()->assertJsonPath('message', 'Perfil não encontrado.');

        $this->getJson('/api/profiles/ana')
            ->assertOk()
            ->assertJsonPath('properties_count', 1)
            ->assertJsonCount(1, 'properties')
            ->assertJsonMissingPath('phone')
            ->assertJsonMissingPath('email');

        $this->getJson('/api/profiles')->assertOk()->assertJsonCount(1)->assertJsonMissingPath('0.properties');
    }
}
