<?php

namespace Database\Factories;

use App\Models\TesterGameStat;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TesterGameStat>
 */
class TesterGameStatFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'date' => today()->toDateString(),
            'game_code' => 'slots',
            'game_name' => 'Slots',
            'rounds' => fake()->numberBetween(0, 50),
            'stake' => fake()->randomFloat(2, 0, 500),
            'payout' => fake()->randomFloat(2, 0, 500),
        ];
    }
}
