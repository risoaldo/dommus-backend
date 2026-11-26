<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\Property;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class LeadTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, mixed>
     */
    private function payload(Property $property, array $overrides = []): array
    {
        return [
            'property_id' => $property->id,
            'name' => 'Maria Souza',
            'phone' => '(88) 98888-7777',
            'is_mcmv' => true,
            'monthly_income' => 2600,
            'income_type' => 'formal',
            'has_fgts' => 'yes',
            'owns_property' => 'no',
            'down_payment' => 5000,
            'timeframe' => '6_months',
            'message' => 'Posso visitar no sábado?',
            'simulated_track' => '1',
            'simulated_installment' => 612,
            'consent' => true,
            'consent_text' => 'Autorizo o envio dos meus dados para Construtora X.',
            'consent_version' => '2026-11-09',
            ...$overrides,
        ];
    }

    #[Test]
    public function creates_lead_for_the_property_owner_without_exposing_ip(): void
    {
        $property = Property::factory()->create();

        $this->withHeader('User-Agent', 'Mozilla/5.0')
            ->postJson('/api/leads', $this->payload($property, ['advertiser_id' => 999, 'status' => 'closed']))
            ->assertCreated()
            ->assertJsonPath('advertiser_id', $property->user_id)
            ->assertJsonPath('phone', '88988887777')
            ->assertJsonPath('status', 'new')
            ->assertJsonPath('is_mcmv', true)
            ->assertJsonPath('monthly_income', 2600)
            ->assertJsonPath('simulated_track', '1')
            ->assertJsonPath('property.id', $property->id)
            ->assertJsonMissingPath('ip')
            ->assertJsonMissingPath('user_agent');

        $lead = Lead::sole();
        $this->assertSame('Mozilla/5.0', $lead->user_agent);
        $this->assertNotNull($lead->ip);
        $this->assertSame('Autorizo o envio dos meus dados para Construtora X.', $lead->consent_text);
    }

    #[Test]
    public function mcmv_profile_is_dropped_when_not_mcmv(): void
    {
        $property = Property::factory()->create();

        $this->postJson('/api/leads', $this->payload($property, ['is_mcmv' => false]))
            ->assertCreated()
            ->assertJsonPath('monthly_income', null)
            ->assertJsonPath('timeframe', null)
            ->assertJsonPath('simulated_track', null);
    }

    #[Test]
    public function mcmv_lead_requires_income_and_timeframe(): void
    {
        $property = Property::factory()->create();

        $this->postJson('/api/leads', $this->payload($property, ['monthly_income' => null]))
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Informe a renda familiar.');

        $this->postJson('/api/leads', $this->payload($property, ['timeframe' => null]))
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Escolha quando pretende comprar.');
    }

    #[Test]
    public function consent_is_required(): void
    {
        $property = Property::factory()->create();

        $this->postJson('/api/leads', $this->payload($property, ['consent' => false]))
            ->assertUnprocessable()
            ->assertJsonPath('message', 'É preciso autorizar o envio dos dados.');
    }

    #[Test]
    public function same_phone_on_same_property_within_24h_returns_the_existing_lead(): void
    {
        $property = Property::factory()->create();

        $first = $this->postJson('/api/leads', $this->payload($property))->assertCreated()->json('id');
        $this->postJson('/api/leads', $this->payload($property, ['phone' => '88988887777']))->assertOk()->assertJsonPath('id', $first);

        $this->travel(25)->hours();
        $this->postJson('/api/leads', $this->payload($property))->assertCreated();
        $this->assertDatabaseCount('leads', 2);
    }

    #[Test]
    public function hidden_or_pending_property_does_not_accept_leads(): void
    {
        foreach ([Property::factory()->hidden()->create(), Property::factory()->pending()->create()] as $property) {
            $this->postJson('/api/leads', $this->payload($property))
                ->assertUnprocessable()
                ->assertJsonPath('message', 'Este anúncio não está mais disponível.');
        }
    }

    #[Test]
    public function advertiser_lists_only_own_leads_newest_first(): void
    {
        $property = Property::factory()->create();
        $older = Lead::factory()->for($property)->create(['created_at' => now()->subDay()]);
        $newer = Lead::factory()->for($property)->create();
        Lead::factory()->create();

        $this->actingAsJwt($property->user)
            ->getJson('/api/my-leads')
            ->assertOk()
            ->assertJsonCount(2)
            ->assertJsonPath('0.id', $newer->id)
            ->assertJsonPath('1.id', $older->id)
            ->assertJsonPath('0.property.id', $property->id)
            ->assertJsonPath('0.property.title', $property->title)
            ->assertJsonPath('0.property.neighborhood', $property->neighborhood)
            ->assertJsonPath('0.property.price', fn ($price) => (float) $price === $property->price);
    }

    #[Test]
    public function only_the_advertiser_updates_status_and_notes(): void
    {
        $lead = Lead::factory()->create();

        $this->actingAsJwt(User::factory()->create())
            ->patchJson("/api/leads/{$lead->id}", ['status' => 'contacted'])
            ->assertForbidden();

        $this->actingAsJwt($lead->advertiser)
            ->patchJson("/api/leads/{$lead->id}", ['status' => 'contacted', 'notes' => 'Ligar sábado', 'name' => 'Outro'])
            ->assertOk()
            ->assertJsonPath('status', 'contacted')
            ->assertJsonPath('notes', 'Ligar sábado')
            ->assertJsonPath('name', $lead->name);
    }

    #[Test]
    public function lead_phone_needs_valid_ddd_and_mobile_nine(): void
    {
        $property = Property::factory()->create();

        $this->postJson('/api/leads', $this->payload($property, ['phone' => '(10) 98888-7777']))
            ->assertUnprocessable()
            ->assertJsonPath('message', 'DDD inválido.');

        $this->postJson('/api/leads', $this->payload($property, ['phone' => '(88) 78888-7777']))
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Celular precisa começar com 9 depois do DDD.');

        $this->postJson('/api/leads', $this->payload($property, ['phone' => '']))
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Informe o WhatsApp com DDD.');
    }
}
