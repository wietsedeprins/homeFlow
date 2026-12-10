<?php

namespace Database\Factories;

use App\Models\Organization;
use App\Models\Property;
use App\Models\WorkOrder;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Note: a work order needs an active grant of its organization on the property to be visible;
 * tests add one with shareWith().
 *
 * @extends Factory<WorkOrder>
 */
class WorkOrderFactory extends Factory
{
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'number' => fake()->unique()->numberBetween(1, 999999),
            'property_id' => Property::factory(),
            'title' => 'Interventie '.fake()->numberBetween(1, 9999),
            'status' => 'new',
            'priority' => 'normal',
        ];
    }
}
