<?php

namespace Database\Factories;

use App\Models\Asset;
use App\Models\AssetCategory;
use App\Models\Property;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Uses the synced platform category "other" (present after migrations) unless given one.
 *
 * @extends Factory<Asset>
 */
class AssetFactory extends Factory
{
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'asset_category_id' => fn () => AssetCategory::query()->where('slug', 'other')->value('id') ?? AssetCategory::factory(),
            'name' => 'Installatie '.fake()->unique()->numberBetween(1, 99999),
            'brand' => fake()->randomElement(['Testmerk', 'Voorbeeld', 'Demo']),
            'model' => 'X-'.fake()->numberBetween(100, 999),
            'serial_number' => strtoupper(fake()->bothify('SN-####-????')),
            'status' => 'in_use',
            'field_values' => [],
        ];
    }

    public function archived(): static
    {
        return $this->state(fn () => ['archived_at' => now()]);
    }
}
