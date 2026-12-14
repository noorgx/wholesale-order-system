<?php

namespace Database\Factories;

use App\Models\Customer;
use App\Models\PriceTier;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Customer> */
class CustomerFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->company(),
            'vat_number' => 'DE'.fake()->numerify('#########'),
            'email' => fake()->unique()->companyEmail(),
            'billing_address' => fake()->streetAddress()."\n".fake()->postcode().' '.fake()->city(),
            'price_tier_id' => PriceTier::factory(),
            'credit_limit_cents' => 5_000_000,
            'payment_terms_days' => 30,
        ];
    }
}
