<?php

namespace Database\Factories;

use App\Models\AssetCategory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AssetCategory>
 */
class AssetCategoryFactory extends Factory
{
    public function definition(): array
    {
        $number = fake()->unique()->numberBetween(1, 99999);

        return [
            'slug' => "test_category_{$number}",
            'name' => "Testcategorie {$number}",
            'sort_order' => 100,
            'is_active' => true,
        ];
    }
}
