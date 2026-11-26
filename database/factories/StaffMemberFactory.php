<?php

namespace Database\Factories;

use App\Models\StaffMember;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StaffMember>
 */
class StaffMemberFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->state(['account_type' => null]),
            'full_name' => fake()->name(),
            'role' => 'admin',
            'is_active' => true,
            'started_at' => now()->toDateString(),
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false, 'ended_at' => now()->toDateString()]);
    }
}
