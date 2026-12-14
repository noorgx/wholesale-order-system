<?php

namespace Database\Factories;

use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Product> */
class ProductFactory extends Factory
{
    public function definition(): array
    {
        return [
            'sku' => strtoupper(fake()->unique()->bothify('??-#####')),
            'name' => ucfirst(implode(' ', (array) fake()->words(3))),
            'description' => fake()->sentence(),
            'category' => fake()->randomElement(['Fasteners', 'Packaging', 'Cleaning', 'Safety', 'Electrical']),
            'unit' => 'each',
            'list_price_cents' => fake()->numberBetween(100, 50_000),
            'tax_rate_bps' => 1900,
            'active' => true,
        ];
    }
}
