<?php

namespace Tests\Feature;

use App\Models\Property;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Os mesmos cenários de dommus-frontend/src/services/mockApi.test.ts (seção 15),
 * rodando sobre o seed com os IDs do mock do front.
 */
class FrontendScenariosTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    private const JOAO_CASA = 1;

    private const JOAO_TERRENO = 3;

    private const FEATURED = 6;

    private const MARIA_PENDENTE = 8;

    /** Particular, aprovado, localização aproximada (Rua Padre Cícero, 210). */
    private const MARIA_APROVADO = 9;

    private const SEM_MAPA = 26;

    private const VENDIDO = 17;

    private const RESERVADO = 22;

    private const ALUGADO = 24;

    private function loginAs(string $email): User
    {
        $user = User::where('email', $email)->firstOrFail();
        $this->actingAsJwt($user);

        return $user;
    }

    /**
     * @return list<int>
     */
    private function publicIds(): array
    {
        $ids = [];
        $page = 1;

        do {
            $response = $this->getJson("/api/properties?per_page=24&page={$page}");
            $ids = [...$ids, ...$response->json('data.*.id')];
            $page++;
        } while ($page <= $response->json('last_page'));

        return $ids;
    }

    /**
     * @return array<string, mixed>
     */
    private function lead(int $propertyId): array
    {
        return [
            'property_id' => $propertyId,
            'name' => 'Fulano de Tal',
            'phone' => '88999998888',
            'is_mcmv' => false,
            'consent' => true,
            'consent_text' => 'Autorizo',
            'consent_version' => '1',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function newProperty(array $overrides = []): array
    {
        return [
            'title' => 'Terceiro imóvel para alugar',
            'description' => 'Casa simples para alugar perto do centro da cidade.',
            'type' => 'house',
            'transaction_type' => 'rent',
            'price' => 500,
            'area' => 50,
            'street' => 'Rua C',
            'neighborhood' => 'Centro',
            'zip_code' => '63430-000',
            ...$overrides,
        ];
    }

    #[Test]
    public function available_and_reserved_are_listed_but_sold_rented_and_pending_are_not(): void
    {
        $ids = $this->publicIds();

        $this->assertContains(self::JOAO_CASA, $ids);
        $this->assertContains(self::RESERVADO, $ids);
        $this->assertNotContains(self::VENDIDO, $ids);
        $this->assertNotContains(self::ALUGADO, $ids);
        $this->assertNotContains(self::MARIA_PENDENTE, $ids);
    }

    #[Test]
    public function direct_link_to_sold_or_rented_property_still_opens(): void
    {
        $this->getJson('/api/properties/'.self::VENDIDO)->assertOk()->assertJsonPath('status', 'sold');
        $this->getJson('/api/properties/'.self::ALUGADO)->assertOk()->assertJsonPath('status', 'rented');
    }

    #[Test]
    public function pending_property_does_not_open_for_visitors(): void
    {
        $this->getJson('/api/properties/'.self::MARIA_PENDENTE)
            ->assertNotFound()
            ->assertJsonPath('message', 'Imóvel não encontrado.');
    }

    #[Test]
    public function filters_by_mcmv_and_by_particular_on_the_server(): void
    {
        $mcmv = $this->getJson('/api/properties?accepts_financing=1&per_page=24')->assertOk()->json('data');
        $this->assertNotEmpty($mcmv);
        $this->assertTrue(collect($mcmv)->every(fn (array $p) => $p['accepts_financing'] === true));

        $owners = $this->getJson('/api/properties?advertiser_type=particular&per_page=24')->assertOk()->json('data');
        $this->assertNotEmpty($owners);
        $this->assertTrue(collect($owners)->every(fn (array $p) => $p['user']['account_type'] === 'particular'));
    }

    #[Test]
    public function text_filter_sent_as_list_returns_empty_list_instead_of_error(): void
    {
        foreach (['type', 'transaction_type', 'neighborhood', 'advertiser_type', 'q'] as $filter) {
            $this->getJson("/api/properties?{$filter}[]=Centro")
                ->assertOk()
                ->assertJsonPath('total', 0);
        }
    }

    #[Test]
    public function team_pick_comes_first_in_featured(): void
    {
        $this->getJson('/api/properties/featured?limit=6')->assertOk()->assertJsonPath('0.id', self::FEATURED);
    }

    #[Test]
    public function featured_has_at_most_one_property_per_advertiser_when_there_are_enough(): void
    {
        $owners = $this->getJson('/api/properties/featured?limit=6')->json('*.user_id');

        $this->assertCount(6, $owners);
        $this->assertSame(count($owners), count(array_unique($owners)));
    }

    #[Test]
    public function reserved_sold_and_rented_are_not_featured(): void
    {
        $ids = $this->getJson('/api/properties/featured?limit=12')->json('*.id');

        $this->assertNotContains(self::RESERVADO, $ids);
        $this->assertNotContains(self::VENDIDO, $ids);
        $this->assertNotContains(self::ALUGADO, $ids);
    }

    #[Test]
    public function team_can_only_feature_available_properties(): void
    {
        $this->loginAs('admin@dommus.com');

        $this->putJson('/api/admin/properties/'.self::RESERVADO.'/featured', ['is_featured' => true])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Só dá para destacar anúncio aprovado, visível e disponível.');

        $this->putJson('/api/admin/properties/'.self::JOAO_TERRENO.'/featured', ['is_featured' => true])
            ->assertOk()
            ->assertJsonPath('is_featured', true)
            ->assertJsonPath('featured_at', fn ($value) => $value !== null);
    }

    #[Test]
    public function same_visitor_counts_once_every_24_hours(): void
    {
        $before = Property::find(self::JOAO_CASA)->views;

        $this->postJson('/api/properties/'.self::JOAO_CASA.'/views', ['visitor_id' => 'visitante-a'])->assertExactJson(['counted' => true]);
        $this->postJson('/api/properties/'.self::JOAO_CASA.'/views', ['visitor_id' => 'visitante-a'])->assertExactJson(['counted' => false]);
        $this->postJson('/api/properties/'.self::JOAO_CASA.'/views', ['visitor_id' => 'visitante-b'])->assertExactJson(['counted' => true]);

        $this->assertSame($before + 2, Property::find(self::JOAO_CASA)->views);

        $this->travel(25)->hours();
        $this->postJson('/api/properties/'.self::JOAO_CASA.'/views', ['visitor_id' => 'visitante-a'])->assertExactJson(['counted' => true]);
    }

    #[Test]
    public function owner_and_team_views_are_not_counted(): void
    {
        $before = Property::find(self::JOAO_CASA)->views;

        $this->loginAs('joao@dommus.com');
        $this->postJson('/api/properties/'.self::JOAO_CASA.'/views', ['visitor_id' => 'dono'])->assertExactJson(['counted' => false]);

        $this->loginAs('admin@dommus.com');
        $this->postJson('/api/properties/'.self::JOAO_CASA.'/views', ['visitor_id' => 'equipe'])->assertExactJson(['counted' => false]);

        $this->assertSame($before, Property::find(self::JOAO_CASA)->views);
    }

    #[Test]
    public function bots_are_not_counted(): void
    {
        $this->withHeader('User-Agent', 'WhatsApp/2.23')
            ->postJson('/api/properties/'.self::JOAO_CASA.'/views', ['visitor_id' => 'robo'])
            ->assertExactJson(['counted' => false]);
    }

    #[Test]
    public function dashboard_sums_7_and_30_day_views(): void
    {
        $this->postJson('/api/properties/'.self::JOAO_CASA.'/views', ['visitor_id' => 'visitante-c']);
        $this->loginAs('joao@dommus.com');

        $stats = collect($this->getJson('/api/my-properties/stats')->assertOk()->json())
            ->firstWhere('property_id', self::JOAO_CASA);

        $this->assertGreaterThanOrEqual(1, $stats['views_7d']);
        $this->assertGreaterThanOrEqual($stats['views_7d'], $stats['views_30d']);
        $this->assertGreaterThanOrEqual($stats['views_30d'], $stats['views_total']);
        $this->assertSame(2, $stats['leads_total']);
    }

    #[Test]
    public function reserved_property_still_accepts_leads(): void
    {
        $this->postJson('/api/leads', $this->lead(self::RESERVADO))
            ->assertCreated()
            ->assertJsonPath('property_id', self::RESERVADO);
    }

    #[Test]
    public function sold_and_rented_properties_refuse_leads(): void
    {
        $this->postJson('/api/leads', $this->lead(self::VENDIDO))
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Este imóvel já foi vendido.');

        $this->postJson('/api/leads', $this->lead(self::ALUGADO))
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Este imóvel já foi alugado.');
    }

    #[Test]
    public function editing_an_approved_property_or_its_status_keeps_it_approved(): void
    {
        $this->loginAs('joao@dommus.com');

        $this->putJson('/api/properties/'.self::JOAO_TERRENO, ['title' => 'Terreno com novo título'])
            ->assertOk()
            ->assertJsonPath('moderation_status', 'approved');

        $this->putJson('/api/properties/'.self::JOAO_TERRENO, ['status' => 'sold'])
            ->assertOk()
            ->assertJsonPath('moderation_status', 'approved');
    }

    #[Test]
    public function unmarking_sold_returns_property_to_search_without_review(): void
    {
        $this->loginAs('ribeiro@ribeiroconstrucoes.com');

        $this->putJson('/api/properties/'.self::VENDIDO, ['status' => 'available'])
            ->assertOk()
            ->assertJsonPath('moderation_status', 'approved');

        $this->withoutToken();
        $this->assertContains(self::VENDIDO, $this->publicIds());
    }

    #[Test]
    public function fixing_a_rejected_property_sends_it_back_to_review(): void
    {
        $this->loginAs('admin@dommus.com');
        $this->postJson('/api/admin/properties/'.self::JOAO_CASA.'/reject', ['reason' => 'Fotos com contato do anunciante.'])->assertOk();

        $this->loginAs('joao@dommus.com');
        $this->putJson('/api/properties/'.self::JOAO_CASA, ['title' => 'Casa corrigida no Centro'])
            ->assertOk()
            ->assertJsonPath('moderation_status', 'pending')
            ->assertJsonPath('moderation_reason', null);
    }

    #[Test]
    public function rejecting_removes_the_featured_flag(): void
    {
        $this->loginAs('admin@dommus.com');

        $this->postJson('/api/admin/properties/'.self::FEATURED.'/reject', ['reason' => 'Informações incorretas no anúncio.'])
            ->assertOk()
            ->assertJsonPath('is_featured', false)
            ->assertJsonPath('featured_at', null);
    }

    #[Test]
    public function new_property_starts_pending(): void
    {
        $this->loginAs('joao@dommus.com');

        $this->postJson('/api/properties', $this->newProperty(['transaction_type' => 'sale', 'price' => 100000]))
            ->assertCreated()
            ->assertJsonPath('moderation_status', 'pending')
            ->assertJsonPath('images', []);
    }

    #[Test]
    public function particular_with_two_open_listings_cannot_create_a_third(): void
    {
        $this->loginAs('maria@dommus.com');

        $this->postJson('/api/properties', $this->newProperty())
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Contas de particular podem ter até 2 anúncios em aberto. Marque um como vendido ou alugado, ou exclua um anúncio.');
    }

    #[Test]
    public function marking_one_as_rented_frees_a_slot(): void
    {
        $this->loginAs('maria@dommus.com');

        $this->putJson('/api/properties/9', ['status' => 'rented'])->assertOk();
        $this->postJson('/api/properties', $this->newProperty())->assertCreated();
    }

    #[Test]
    public function reopening_a_rented_property_respects_the_limit(): void
    {
        $this->loginAs('maria@dommus.com');

        $this->putJson('/api/properties/9', ['status' => 'rented'])->assertOk();
        $this->postJson('/api/properties', $this->newProperty())->assertCreated();

        $this->putJson('/api/properties/9', ['status' => 'available'])
            ->assertUnprocessable()
            ->assertJsonPath('message', fn (string $message) => str_contains($message, 'até 2 anúncios'));

        $this->assertSame('rented', Property::find(9)->status);
    }

    #[Test]
    public function other_account_types_have_no_limit(): void
    {
        $this->loginAs('vendas@sertaolar.com');

        foreach ([1, 2, 3] as $i) {
            $this->postJson('/api/properties', $this->newProperty(['title' => "Casa para alugar número {$i}"]))->assertCreated();
        }
    }

    #[Test]
    public function neighborhoods_count_only_public_properties(): void
    {
        $neighborhoods = collect($this->getJson('/api/properties/neighborhoods')->assertOk()->json());

        $this->assertSame(['name' => 'Centro', 'count' => 9], $neighborhoods->first());
        $this->assertNull($neighborhoods->firstWhere('name', 'São Sebastião'));
    }

    #[Test]
    public function exact_location_goes_to_the_public_with_the_point_and_number(): void
    {
        $response = $this->getJson('/api/properties/'.self::JOAO_CASA)->assertOk();

        $this->assertTrue($response->json('show_exact_location'));
        $this->assertIsFloat($response->json('latitude'));
        $this->assertSame('123', $response->json('number'));
    }

    #[Test]
    public function approximate_location_hides_the_point_and_number_from_the_public(): void
    {
        $exact = Property::find(self::MARIA_APROVADO);

        $public = $this->getJson('/api/properties/'.self::MARIA_APROVADO)->assertOk();

        $this->assertFalse($public->json('show_exact_location'));
        $this->assertNull($public->json('number'));
        $shown = [$public->json('latitude'), $public->json('longitude')];
        $this->assertNotEquals([$exact->latitude, $exact->longitude], $shown);
        $this->assertLessThan(Property::APPROXIMATE_RADIUS_METERS, $this->distanceMeters([$exact->latitude, $exact->longitude], $shown));

        $again = $this->getJson('/api/properties/'.self::MARIA_APROVADO)->json();
        $this->assertSame($shown, [$again['latitude'], $again['longitude']]);

        $listed = collect($this->getJson('/api/properties?advertiser_type=particular&per_page=24')->json('data'))
            ->firstWhere('id', self::MARIA_APROVADO);
        $this->assertNull($listed['number']);
        $this->assertSame($shown, [$listed['latitude'], $listed['longitude']]);

        $featured = collect($this->getJson('/api/properties/featured?limit=20')->json())->firstWhere('id', self::MARIA_APROVADO);
        if ($featured !== null) {
            $this->assertSame($shown, [$featured['latitude'], $featured['longitude']]);
        }

        $profile = collect($this->getJson('/api/profiles/'.$exact->user->username)->json('properties'))
            ->firstWhere('id', self::MARIA_APROVADO);
        $this->assertNull($profile['number']);
        $this->assertSame($shown, [$profile['latitude'], $profile['longitude']]);
    }

    #[Test]
    public function owner_sees_the_exact_point_and_number(): void
    {
        $exact = Property::find(self::MARIA_APROVADO);
        $this->loginAs('maria@dommus.com');

        $this->getJson('/api/properties/'.self::MARIA_APROVADO)
            ->assertOk()
            ->assertJsonPath('number', '210')
            ->assertJsonPath('latitude', $exact->latitude)
            ->assertJsonPath('longitude', $exact->longitude);

        $mine = collect($this->getJson('/api/my-properties')->json())->firstWhere('id', self::MARIA_APROVADO);
        $this->assertSame($exact->latitude, $mine['latitude']);
        $this->assertSame('210', $mine['number']);
    }

    #[Test]
    public function team_sees_the_exact_point_and_number(): void
    {
        $exact = Property::find(self::MARIA_APROVADO);
        $this->loginAs('admin@dommus.com');

        $this->getJson('/api/admin/properties/'.self::MARIA_APROVADO)
            ->assertOk()
            ->assertJsonPath('number', '210')
            ->assertJsonPath('latitude', $exact->latitude);

        $this->getJson('/api/properties/'.self::MARIA_APROVADO)
            ->assertOk()
            ->assertJsonPath('number', '210')
            ->assertJsonPath('latitude', $exact->latitude);
    }

    #[Test]
    public function location_is_optional(): void
    {
        $this->getJson('/api/properties/'.self::SEM_MAPA)
            ->assertOk()
            ->assertJsonPath('latitude', null)
            ->assertJsonPath('longitude', null);
    }

    #[Test]
    public function creating_saves_the_point_and_refuses_latitude_without_longitude(): void
    {
        $this->loginAs('joao@dommus.com');
        $base = $this->newProperty(['title' => 'Casa com mapa no centro']);

        $created = $this->postJson('/api/properties', [...$base, 'latitude' => -6.4, 'longitude' => -38.86, 'show_exact_location' => false])
            ->assertCreated()
            ->assertJsonPath('latitude', -6.4)
            ->assertJsonPath('longitude', -38.86)
            ->assertJsonPath('show_exact_location', false);

        $this->postJson('/api/properties', [...$base, 'latitude' => -6.4])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Informe a latitude e a longitude juntas.');

        $this->putJson('/api/properties/'.$created->json('id'), ['latitude' => -6.4])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('longitude');

        $this->putJson('/api/properties/'.$created->json('id'), ['latitude' => 200, 'longitude' => 0])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'A localização no mapa é inválida.');

        $this->putJson('/api/properties/'.$created->json('id'), ['latitude' => null, 'longitude' => null])
            ->assertOk()
            ->assertJsonPath('latitude', null);
    }

    #[Test]
    public function new_property_without_location_flag_defaults_to_exact(): void
    {
        $this->loginAs('joao@dommus.com');

        $this->postJson('/api/properties', $this->newProperty(['title' => 'Casa sem ponto no mapa']))
            ->assertCreated()
            ->assertJsonPath('show_exact_location', true)
            ->assertJsonPath('latitude', null);
    }

    #[Test]
    public function moving_the_point_of_an_approved_property_keeps_it_approved(): void
    {
        $this->loginAs('joao@dommus.com');

        $this->putJson('/api/properties/'.self::JOAO_TERRENO, ['latitude' => -6.39, 'longitude' => -38.87])
            ->assertOk()
            ->assertJsonPath('moderation_status', 'approved')
            ->assertJsonPath('latitude', -6.39);
    }

    #[Test]
    public function moving_the_point_of_a_rejected_property_sends_it_back_to_review(): void
    {
        Property::whereKey(self::JOAO_TERRENO)->update(['moderation_status' => 'rejected', 'moderation_reason' => 'Fotos ruins']);
        $this->loginAs('joao@dommus.com');

        $this->putJson('/api/properties/'.self::JOAO_TERRENO, ['latitude' => -6.39, 'longitude' => -38.87])
            ->assertOk()
            ->assertJsonPath('moderation_status', 'pending');
    }

    /**
     * @param  array{0: float, 1: float}  $from
     * @param  array{0: float, 1: float}  $to
     */
    private function distanceMeters(array $from, array $to): float
    {
        [$fromLatitude, $fromLongitude] = array_map('deg2rad', $from);
        [$toLatitude, $toLongitude] = array_map('deg2rad', $to);
        $haversine = sin(($toLatitude - $fromLatitude) / 2) ** 2
            + cos($fromLatitude) * cos($toLatitude) * sin(($toLongitude - $fromLongitude) / 2) ** 2;

        return 2 * 6371000 * asin(sqrt($haversine));
    }
}
