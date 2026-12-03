<?php

namespace Database\Factories;

use App\Models\StaffMember;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->name();

        return [
            'name' => $name,
            'email' => fake()->unique()->safeEmail(),
            'password' => static::$password ??= Hash::make('123456'),
            'phone' => '889'.fake()->numerify('########'),
            'username' => Str::slug($name).'-'.fake()->unique()->numberBetween(1, 999999),
            'account_type' => 'construtora',
            'creci' => null,
            'bio' => null,
            'avatar' => null,
            'remember_token' => Str::random(10),
        ];
    }

    public function corretor(): static
    {
        return $this->state(fn () => ['account_type' => 'corretor', 'creci' => 'CE '.fake()->numerify('#####').'-F']);
    }

    public function particular(): static
    {
        return $this->state(fn () => ['account_type' => 'particular', 'creci' => null]);
    }

    public function suspended(string $reason = 'Golpe ou fraude'): static
    {
        return $this->state(fn () => ['suspended_at' => now(), 'suspended_reason' => $reason]);
    }

    /**
     * Conta da equipe Dommus com papel admin ativo (seção 5.2).
     */
    public function admin(): static
    {
        return $this->state(fn () => ['account_type' => null, 'creci' => null])
            ->afterCreating(fn (User $user) => StaffMember::factory()->for($user)->create());
    }
}
