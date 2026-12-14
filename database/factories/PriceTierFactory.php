<?php

namespace Database\Factories;

use App\Models\PriceTier;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<PriceTier> */
class PriceTierFactory extends Factory
{
    public function definition(): array
    {
        return ['name' => fake()->unique()->word().' tier', 'discount_bps' => 0];
    }
}
