<?php

namespace Database\Factories;

use App\Models\PayoutBudget;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PayoutBudget>
 */
class PayoutBudgetFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'cap' => 20000,
            'spent' => 0,
        ];
    }
}
