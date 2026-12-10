<?php

namespace Database\Factories;

use App\Models\Property;
use App\Models\PropertyOwnership;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PropertyOwnership>
 */
class PropertyOwnershipFactory extends Factory
{
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'user_id' => User::factory(),
            'valid_from' => now(),
        ];
    }

    public function ended(): static
    {
        return $this->state(fn () => ['valid_until' => now()]);
    }
}
