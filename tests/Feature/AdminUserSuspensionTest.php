<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\Property;
use App\Models\PropertyImage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Suspender, reativar e excluir anunciante pelo /admin (seção 6.13).
 */
class AdminUserSuspensionTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function only_admin_can_suspend_unsuspend_or_delete(): void
    {
        $target = User::factory()->corretor()->create();

        $this->postJson("/api/admin/users/{$target->id}/suspend", ['reason' => 'Golpe'])->assertUnauthorized();

        $other = User::factory()->create();
        $this->actingAsJwt($other)->postJson("/api/admin/users/{$target->id}/suspend", ['reason' => 'Golpe'])->assertForbidden();
        $this->actingAsJwt($other)->postJson("/api/admin/users/{$target->id}/unsuspend")->assertForbidden();
        $this->actingAsJwt($other)->deleteJson("/api/admin/users/{$target->id}", ['email' => $target->email])->assertForbidden();

        $this->assertNull($target->fresh()->suspended_at);
    }

    #[Test]
    public function suspending_requires_a_reason_and_refuses_staff(): void
    {
        $admin = User::factory()->admin()->create();
        $target = User::factory()->create();

        $this->actingAsJwt($admin)
            ->postJson("/api/admin/users/{$target->id}/suspend", ['reason' => '  '])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Informe o motivo da suspensão.');

        $otherAdmin = User::factory()->admin()->create();
        $this->actingAsJwt($admin)
            ->postJson("/api/admin/users/{$otherAdmin->id}/suspend", ['reason' => 'Teste'])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Não dá para suspender uma conta da equipe Dommus.');
    }

    #[Test]
    public function suspending_cuts_access_and_hides_listings_from_the_site(): void
    {
        $admin = User::factory()->admin()->create();
        $owner = User::factory()->corretor()->create(['email' => 'golpista@dommus.com']);
        $property = Property::factory()->for($owner)->create(['is_featured' => true, 'featured_at' => now()]);
        $ownerToken = $this->openJwtSession($owner)->accessToken;

        $this->getJson('/api/properties')->assertJsonPath('total', 1);

        $this->actingAsJwt($admin)
            ->postJson("/api/admin/users/{$owner->id}/suspend", ['reason' => 'Golpe ou fraude: pediu sinal por Pix'])
            ->assertOk()
            ->assertJsonPath('id', $owner->id)
            ->assertJsonPath('suspended_reason', 'Golpe ou fraude: pediu sinal por Pix')
            ->assertJsonPath('properties_count', 1);

        $owner->refresh();
        $this->assertNotNull($owner->suspended_at);
        $this->assertSame($admin->id, $owner->suspended_by);
        $this->assertFalse($property->fresh()->is_featured);

        // Sessão aberta deixa de valer na hora
        $this->app['auth']->forgetGuards();
        $this->withToken($ownerToken)->getJson('/api/user')->assertUnauthorized();

        // Login com a senha certa mostra o aviso; com a errada, a mensagem de sempre
        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Authorization' => ''])
            ->postJson('/api/login', ['email' => 'golpista@dommus.com', 'password' => '123456'])
            ->assertUnprocessable()
            ->assertJsonPath('message', User::SUSPENDED_MESSAGE);
        $this->postJson('/api/login', ['email' => 'golpista@dommus.com', 'password' => 'errada'])
            ->assertJsonPath('message', 'E-mail ou senha incorretos.');

        // Some da busca, dos destaques, do link direto e do perfil público
        $this->getJson('/api/properties')->assertJsonPath('total', 0);
        $this->getJson('/api/properties/featured')->assertJsonCount(0);
        $this->getJson("/api/properties/{$property->id}")->assertNotFound();
        $this->getJson("/api/profiles/{$owner->username}")->assertNotFound();
        $this->getJson('/api/profiles')->assertJsonMissing(['username' => $owner->username]);

        // A equipe continua vendo tudo
        $this->actingAsJwt($admin)->getJson("/api/admin/properties/{$property->id}")->assertOk();
        $this->actingAsJwt($admin)
            ->getJson('/api/admin/users')
            ->assertJsonPath('0.id', $owner->id)
            ->assertJsonPath('0.suspended_reason', 'Golpe ou fraude: pediu sinal por Pix');
        $this->actingAsJwt($admin)->getJson('/api/admin/stats')->assertJsonPath('properties.published', 0);
    }

    #[Test]
    public function unsuspending_brings_back_access_and_listings_as_they_were(): void
    {
        $admin = User::factory()->admin()->create();
        $owner = User::factory()->suspended()->create(['email' => 'volta@dommus.com']);
        Property::factory()->for($owner)->create();
        Property::factory()->for($owner)->pending()->create();

        $this->actingAsJwt($admin)
            ->postJson("/api/admin/users/{$owner->id}/unsuspend")
            ->assertOk()
            ->assertJsonPath('suspended_at', null)
            ->assertJsonPath('suspended_reason', null);

        $this->getJson('/api/properties')->assertJsonPath('total', 1);
        $this->getJson("/api/profiles/{$owner->username}")->assertOk();

        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Authorization' => ''])
            ->postJson('/api/login', ['email' => 'volta@dommus.com', 'password' => '123456'])
            ->assertOk();
    }

    #[Test]
    public function deleting_needs_the_account_email_and_removes_everything(): void
    {
        Storage::fake('public');
        $admin = User::factory()->admin()->create();
        $owner = User::factory()->create(['email' => 'apagar@dommus.com', 'avatar' => 'avatars/9-foto.jpg']);
        Storage::disk('public')->put('avatars/9-foto.jpg', 'x');
        Storage::disk('public')->put('properties/1/a.jpg', 'x');
        $property = Property::factory()->for($owner)->create();
        PropertyImage::factory()->for($property)->create(['path' => 'properties/1/a.jpg']);
        Lead::factory()->for($property)->create();
        $other = Property::factory()->create();

        $this->actingAsJwt($admin)
            ->deleteJson("/api/admin/users/{$owner->id}", ['email' => 'outro@dommus.com'])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'O e-mail digitado não é o desta conta.');
        $this->assertModelExists($owner);

        $this->actingAsJwt($admin)
            ->deleteJson("/api/admin/users/{$owner->id}", ['email' => ' APAGAR@dommus.com '])
            ->assertOk()
            ->assertJsonPath('message', 'Conta excluída.');

        $this->assertModelMissing($owner);
        $this->assertModelMissing($property);
        $this->assertDatabaseCount('leads', 0);
        $this->assertDatabaseCount('property_images', $other->images()->count());
        $this->assertModelExists($other);
        Storage::disk('public')->assertMissing('properties/1/a.jpg');
        Storage::disk('public')->assertMissing('avatars/9-foto.jpg');
    }

    #[Test]
    public function staff_accounts_cannot_be_deleted(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAsJwt($admin)
            ->deleteJson("/api/admin/users/{$admin->id}", ['email' => $admin->email])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Não dá para excluir uma conta da equipe Dommus.');

        $this->assertModelExists($admin);
    }
}
