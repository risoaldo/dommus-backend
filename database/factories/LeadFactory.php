<?php

namespace Database\Factories;

use App\Models\Lead;
use App\Models\Property;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Lead>
 */
class LeadFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'advertiser_id' => fn (array $attributes) => Property::find($attributes['property_id'])->user_id,
            'name' => fake()->name(),
            'phone' => '889'.fake()->numerify('########'),
            'is_mcmv' => false,
            'consent_text' => 'Autorizo o envio dos meus dados ao anunciante deste imóvel.',
            'consent_version' => '2026-11-09',
            'consented_at' => now(),
            'status' => 'new',
        ];
    }
}
