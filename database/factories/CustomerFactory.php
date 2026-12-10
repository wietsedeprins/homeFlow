<?php

namespace Database\Factories;

use App\Domain\Customers\Enums\CustomerType;
use App\Models\Customer;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Fictitious people only (CLAUDE.md, rule 8).
 *
 * @extends Factory<Customer>
 */
class CustomerFactory extends Factory
{
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'customer_type' => CustomerType::Private,
            'display_name' => 'Klant '.fake()->unique()->numberBetween(1, 99999),
            'email' => fake()->unique()->safeEmail(),
            'phone' => null,
        ];
    }

    public function business(): static
    {
        return $this->state(fn () => [
            'customer_type' => CustomerType::Business,
            'company_name' => 'Testbedrijf '.fake()->unique()->numberBetween(1, 9999).' BV',
        ]);
    }

    public function archived(): static
    {
        return $this->state(fn () => ['status' => 'archived', 'archived_at' => now()]);
    }
}
