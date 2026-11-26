<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\Property;
use App\Models\PropertyImage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PropertyManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    /**
     * O formulário de "Editar imóvel" manda tudo a cada salvar (seção 8.4).
     *
     * @return array<string, mixed>
     */
    private function fullForm(Property $property): array
    {
        return [
            ...collect($property->only(Property::CONTENT_FIELDS))->except(['mcmv_track', 'mcmv_down_payment', 'rent_price'])->all(),
            'number' => $property->number ?? '',
        ];
    }

    #[Test]
    public function resaving_a_rejected_property_without_changes_keeps_it_rejected(): void
    {
        $property = Property::factory()->rejected()->create(['price' => 150000, 'features' => ['Garagem', 'Quintal']]);

        $this->actingAsJwt($property->user)
            ->putJson("/api/properties/{$property->id}", $this->fullForm($property->fresh()))
            ->assertOk()
            ->assertJsonPath('moderation_status', 'rejected');

        $this->actingAsJwt($property->user)
            ->putJson("/api/properties/{$property->id}", ['is_active' => false, 'status' => 'reserved'])
            ->assertOk()
            ->assertJsonPath('moderation_status', 'rejected');
    }

    #[Test]
    public function returns_real_types_for_booleans_and_decimals(): void
    {
        $property = Property::factory()->hidden()->create(['price' => 150000.5, 'area' => 70]);

        $this->actingAsJwt($property->user)
            ->getJson('/api/my-properties')
            ->assertOk()
            ->assertJsonPath('0.is_active', false)
            ->assertJsonPath('0.price', 150000.5)
            ->assertJsonPath('0.area', 70)
            ->assertJsonPath('0.accepts_financing', false)
            ->assertJsonPath('0.features', ['Garagem']);
    }

    #[Test]
    public function owner_cannot_change_protected_fields(): void
    {
        $property = Property::factory()->pending()->create();
        $other = User::factory()->create();

        $this->actingAsJwt($property->user)
            ->putJson("/api/properties/{$property->id}", [
                'moderation_status' => 'approved',
                'is_featured' => true,
                'views' => 999,
                'user_id' => $other->id,
            ])
            ->assertOk()
            ->assertJsonPath('moderation_status', 'pending')
            ->assertJsonPath('is_featured', false)
            ->assertJsonPath('views', 0)
            ->assertJsonPath('user_id', $property->user_id);
    }

    #[Test]
    public function only_the_owner_edits_or_deletes(): void
    {
        $property = Property::factory()->create();
        $intruder = User::factory()->create();

        $this->actingAsJwt($intruder)->putJson("/api/properties/{$property->id}", ['title' => 'Invadido pelo vizinho'])->assertForbidden();
        $this->actingAsJwt($intruder)->deleteJson("/api/properties/{$property->id}")->assertForbidden();
        $this->actingAsJwt($intruder)->putJson('/api/properties/99999', ['title' => 'Não existe este'])->assertNotFound();
    }

    #[Test]
    public function staff_cannot_advertise(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAsJwt($admin)
            ->postJson('/api/properties', ['title' => 'Qualquer coisa aqui'])
            ->assertForbidden();
    }

    #[Test]
    public function create_normalizes_neighborhood_and_mcmv_rules(): void
    {
        $user = User::factory()->create();
        $payload = [
            'title' => 'Casa 2 quartos para alugar',
            'description' => 'Casa bem localizada, perto da praça e do comércio.',
            'type' => 'house',
            'transaction_type' => 'rent',
            'price' => 650,
            'area' => 70,
            'street' => 'Rua A',
            'number' => '',
            'neighborhood' => '  cidade   nova ',
            'zip_code' => '63430-000',
            'accepts_financing' => true,
            'mcmv_track' => '2',
            'mcmv_max_value' => 1000,
        ];

        $this->actingAsJwt($user)
            ->postJson('/api/properties', $payload)
            ->assertCreated()
            ->assertJsonPath('neighborhood', 'Cidade Nova')
            ->assertJsonPath('number', null)
            ->assertJsonPath('accepts_financing', false)
            ->assertJsonPath('mcmv_track', null)
            ->assertJsonPath('city', 'Icó')
            ->assertJsonPath('user_id', $user->id);

        $this->actingAsJwt($user)
            ->postJson('/api/properties', [...$payload, 'transaction_type' => 'sale', 'mcmv_track' => null])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Escolha a faixa do programa.');
    }

    #[Test]
    public function owner_sees_hidden_and_pending_properties_but_visitors_do_not(): void
    {
        $hidden = Property::factory()->hidden()->create();
        $pending = Property::factory()->pending()->create();
        $admin = User::factory()->admin()->create();

        $this->getJson("/api/properties/{$hidden->id}")->assertNotFound();
        $this->getJson("/api/properties/{$pending->id}")->assertNotFound();

        $this->actingAsJwt($hidden->user)->getJson("/api/properties/{$hidden->id}")->assertOk();
        $this->actingAsJwt($admin)->getJson("/api/properties/{$pending->id}")->assertOk();
    }

    #[Test]
    public function public_property_hides_owner_email(): void
    {
        $property = Property::factory()->create();

        $this->getJson("/api/properties/{$property->id}")
            ->assertOk()
            ->assertJsonPath('user.username', $property->user->username)
            ->assertJsonMissingPath('user.email');
    }

    #[Test]
    public function upload_reencodes_images_and_sets_the_first_as_cover(): void
    {
        $property = Property::factory()->create();

        $response = $this->actingAsJwt($property->user)
            ->post("/api/properties/{$property->id}/images", [
                'images' => [
                    UploadedFile::fake()->image('capa.png', 2400, 1600),
                    UploadedFile::fake()->image('sala.jpg', 800, 600),
                ],
            ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonCount(2)
            ->assertJsonPath('0.is_primary', true)
            ->assertJsonPath('0.order', 0)
            ->assertJsonPath('1.is_primary', false)
            ->assertJsonPath('1.order', 1);

        $path = PropertyImage::find($response->json('0.id'))->path;
        $this->assertStringEndsWith('.jpg', $path);
        $this->assertSame('/storage/'.$path, $response->json('0.url'));
        Storage::disk('public')->assertExists($path);
        $this->assertSame(1920, getimagesizefromstring(Storage::disk('public')->get($path))[0]);
    }

    #[Test]
    public function upload_limits_to_ten_photos_with_a_ready_message(): void
    {
        $property = Property::factory()->create();
        PropertyImage::factory()->count(9)->for($property)->create();

        $this->actingAsJwt($property->user)
            ->post("/api/properties/{$property->id}/images", [
                'images' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')],
            ], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'O anúncio pode ter no máximo 10 fotos.');
    }

    #[Test]
    public function upload_rejects_large_files_with_a_ready_message(): void
    {
        $property = Property::factory()->create();

        $this->actingAsJwt($property->user)
            ->post("/api/properties/{$property->id}/images", [
                'images' => [UploadedFile::fake()->image('a.jpg')->size(3000)],
            ], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Cada foto pode ter no máximo 2 MB.');
    }

    #[Test]
    public function new_photo_on_a_rejected_property_sends_it_back_to_review(): void
    {
        $property = Property::factory()->rejected()->create();

        $this->actingAsJwt($property->user)
            ->post("/api/properties/{$property->id}/images", ['images' => [UploadedFile::fake()->image('a.jpg')]], ['Accept' => 'application/json'])
            ->assertCreated();

        $this->assertSame('pending', $property->fresh()->moderation_status);
        $this->assertNull($property->fresh()->moderation_reason);
    }

    #[Test]
    public function deleting_the_cover_promotes_the_next_photo(): void
    {
        $property = Property::factory()->create();
        $cover = PropertyImage::factory()->for($property)->create(['path' => 'properties/1/a.jpg', 'is_primary' => true, 'order' => 0]);
        $next = PropertyImage::factory()->for($property)->create(['order' => 1]);
        PropertyImage::factory()->for($property)->count(2)->create(['order' => 2]);
        Storage::disk('public')->put('properties/1/a.jpg', 'x');

        $this->actingAsJwt($property->user)
            ->deleteJson("/api/properties/{$property->id}/images/{$cover->id}")
            ->assertOk()
            ->assertJsonPath('message', 'Foto excluída.');

        $this->assertTrue($next->fresh()->is_primary);
        Storage::disk('public')->assertMissing('properties/1/a.jpg');
    }

    #[Test]
    public function deleting_a_photo_below_the_minimum_is_refused(): void
    {
        $property = Property::factory()->create();
        $photos = PropertyImage::factory()->for($property)->count(3)->create(['path' => 'properties/1/a.jpg']);
        Storage::disk('public')->put('properties/1/a.jpg', 'x');

        $this->actingAsJwt($property->user)
            ->deleteJson("/api/properties/{$property->id}/images/{$photos->first()->id}")
            ->assertUnprocessable()
            ->assertJsonPath('message', 'O anúncio precisa de pelo menos 3 fotos. Adicione uma nova antes de excluir esta.');

        $this->assertSame(3, $property->images()->count());
        Storage::disk('public')->assertExists('properties/1/a.jpg');
    }

    #[Test]
    public function photo_from_another_property_is_404(): void
    {
        $property = Property::factory()->create();
        $foreign = PropertyImage::factory()->create();

        $this->actingAsJwt($property->user)
            ->deleteJson("/api/properties/{$property->id}/images/{$foreign->id}")
            ->assertNotFound()
            ->assertJsonPath('message', 'Foto não encontrada.');
    }

    #[Test]
    public function deleting_a_property_removes_files_and_keeps_leads(): void
    {
        $property = Property::factory()->create();
        PropertyImage::factory()->for($property)->create(['path' => 'properties/9/a.jpg']);
        Storage::disk('public')->put('properties/9/a.jpg', 'x');
        $lead = Lead::factory()->for($property)->create();

        $this->actingAsJwt($property->user)
            ->deleteJson("/api/properties/{$property->id}")
            ->assertOk()
            ->assertJsonPath('message', 'Imóvel excluído com sucesso.');

        $this->assertModelMissing($property);
        $this->assertNull($lead->fresh()->property_id);
        Storage::disk('public')->assertMissing('properties/9/a.jpg');
    }

    #[Test]
    public function avatar_upload_replaces_the_previous_file(): void
    {
        $user = User::factory()->create(['avatar' => 'avatars/old.jpg']);
        Storage::disk('public')->put('avatars/old.jpg', 'x');

        $response = $this->actingAsJwt($user)
            ->post('/api/user/avatar', ['avatar' => UploadedFile::fake()->image('me.png', 600, 600)], ['Accept' => 'application/json'])
            ->assertOk();

        Storage::disk('public')->assertMissing('avatars/old.jpg');
        $this->assertStringStartsWith("/storage/avatars/{$user->id}-", $response->json('avatar'));

        $this->actingAsJwt($user)->deleteJson('/api/user/avatar')->assertOk()->assertJsonPath('avatar', null);
    }

    #[Test]
    public function avatar_validation_uses_a_ready_message(): void
    {
        $user = User::factory()->create();

        $this->actingAsJwt($user)
            ->post('/api/user/avatar', ['avatar' => UploadedFile::fake()->create('doc.pdf', 10, 'application/pdf')], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'A foto precisa ser uma imagem de até 2 MB.');
    }
}
