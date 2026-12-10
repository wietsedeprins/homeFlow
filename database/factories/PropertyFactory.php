<?php

namespace Database\Factories;

use App\Models\Property;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Fictitious addresses only (CLAUDE.md, rule 8).
 *
 * @extends Factory<Property>
 */
class PropertyFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => 'Woning '.fake()->unique()->numberBetween(1, 99999),
            'street' => fake()->randomElement(['Teststraat', 'Voorbeeldlaan', 'Demoweg']),
            'house_number' => (string) fake()->numberBetween(1, 250),
            'unit' => null,
            'postal_code' => (string) fake()->numberBetween(1000, 9999),
            'city' => fake()->randomElement(['Testgem', 'Voorbeeldstad', 'Demodorp']),
            'country_code' => 'BE',
        ];
    }

    public function archived(): static
    {
        return $this->state(fn () => ['status' => 'archived', 'archived_at' => now()]);
    }
}
