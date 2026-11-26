<?php

namespace Database\Factories;

use App\Models\Property;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Por padrão, um anúncio público: aprovado, visível e disponível.
 *
 * @extends Factory<Property>
 */
class PropertyFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'title' => 'Casa '.fake()->numberBetween(1, 4).' quartos no '.fake()->randomElement(['Centro', 'São José', 'Cidade Nova']),
            'description' => fake()->paragraph(4),
            'type' => 'house',
            'transaction_type' => 'sale',
            'price' => fake()->numberBetween(80, 400) * 1000,
            'area' => fake()->numberBetween(50, 300),
            'bedrooms' => fake()->numberBetween(1, 4),
            'bathrooms' => fake()->numberBetween(1, 3),
            'parking_spaces' => fake()->numberBetween(0, 2),
            'street' => 'Rua '.fake()->lastName(),
            'number' => (string) fake()->numberBetween(1, 999),
            'neighborhood' => 'Centro',
            'city' => 'Icó',
            'state' => 'CE',
            'zip_code' => '63430-000',
            'features' => ['Garagem'],
            'status' => 'available',
            'is_active' => true,
            'moderation_status' => 'approved',
            'moderated_at' => now(),
            'accepts_financing' => false,
        ];
    }

    public function pending(): static
    {
        return $this->state(fn () => ['moderation_status' => 'pending', 'moderated_at' => null]);
    }

    public function rejected(string $reason = 'Fotos não correspondem ao imóvel.'): static
    {
        return $this->state(fn () => ['moderation_status' => 'rejected', 'moderation_reason' => $reason]);
    }

    /**
     * @param  'available'|'reserved'|'sold'|'rented'  $status
     */
    public function status(string $status): static
    {
        return $this->state(fn () => ['status' => $status]);
    }

    public function hidden(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }

    public function mcmv(string $track = '1'): static
    {
        return $this->state(fn () => ['accepts_financing' => true, 'mcmv_track' => $track]);
    }

    public function featured(): static
    {
        return $this->state(fn () => ['is_featured' => true, 'featured_at' => now()]);
    }
}
