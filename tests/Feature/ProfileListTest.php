<?php

namespace Tests\Feature;

use App\Models\Property;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * GET /api/profiles com filtros: fileira "Corretores e imobiliárias" da Home e página /corretores.
 * Mesma regra do mockProfileApi.list do front.
 */
class ProfileListTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, User> */
    private function advertisers(): array
    {
        $corretor = User::factory()->corretor()->create(['name' => 'Bruno Corretor', 'username' => 'bruno']);
        $imobiliaria = User::factory()->create(['name' => 'Imobiliária Centro', 'username' => 'centro', 'account_type' => 'imobiliaria', 'creci' => 'CE 1234-J']);
        $construtora = User::factory()->create(['name' => 'Alfa Construtora', 'username' => 'alfa', 'account_type' => 'construtora']);
        $particular = User::factory()->particular()->create(['name' => 'Maria Dona', 'username' => 'maria']);
        $semImovelNoAr = User::factory()->corretor()->create(['name' => 'Carlos Sem Anúncio', 'username' => 'carlos']);

        Property::factory()->count(3)->for($imobiliaria)->create();
        Property::factory()->count(2)->for($corretor)->create();
        Property::factory()->count(2)->for($construtora)->create();
        Property::factory()->for($particular)->create();
        // Só anúncios fora do site: não conta
        Property::factory()->for($semImovelNoAr)->pending()->create();
        Property::factory()->for($semImovelNoAr)->hidden()->create();
        Property::factory()->for($semImovelNoAr)->status('sold')->create();

        return compact('corretor', 'imobiliaria', 'construtora', 'particular', 'semImovelNoAr');
    }

    #[Test]
    public function without_filters_lists_every_advertiser_by_name(): void
    {
        $this->advertisers();

        $this->assertSame(
            ['alfa', 'bruno', 'carlos', 'centro', 'maria'],
            $this->getJson('/api/profiles')->assertOk()->json('*.username'),
        );
    }

    #[Test]
    public function professionals_include_those_without_listings_at_the_end(): void
    {
        $this->advertisers();
        User::factory()->admin()->create(['username' => 'equipe-dommus']);

        $response = $this->getJson('/api/profiles?professionals=1')->assertOk();

        // Página /corretores: 3 imóveis primeiro; empate em 2 vai por nome; corretor sem imóvel no ar no fim.
        // Particular e equipe ficam de fora.
        $this->assertSame(['centro', 'alfa', 'bruno', 'carlos'], $response->json('*.username'));
        $this->assertSame([3, 2, 2, 0], $response->json('*.properties_count'));
        $response->assertJsonMissingPath('0.phone')->assertJsonMissingPath('0.email');
    }

    #[Test]
    public function home_row_only_with_public_properties(): void
    {
        $this->advertisers();

        $this->assertSame(
            ['centro', 'alfa', 'bruno'],
            $this->getJson('/api/profiles?professionals=1&with_properties=1')->assertOk()->json('*.username'),
        );
    }

    #[Test]
    public function filters_by_account_type_and_limits(): void
    {
        $this->advertisers();

        $this->assertSame(
            ['bruno'],
            $this->getJson('/api/profiles?professionals=1&with_properties=1&account_type=corretor')->assertOk()->json('*.username'),
        );
        $this->assertSame(
            ['centro'],
            $this->getJson('/api/profiles?professionals=1&limit=1')->assertOk()->json('*.username'),
        );
    }

    #[Test]
    public function rejects_invalid_filters(): void
    {
        $this->getJson('/api/profiles?account_type=pousada')->assertUnprocessable();
        $this->getJson('/api/profiles?limit=0')->assertUnprocessable();
        $this->getJson('/api/profiles?limit=500')->assertUnprocessable();
        $this->getJson('/api/profiles?professionals=talvez')->assertUnprocessable();
        $this->getJson('/api/profiles?with_properties=talvez')->assertUnprocessable();
    }
}
