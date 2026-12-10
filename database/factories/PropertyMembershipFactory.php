<?php

namespace Database\Factories;

use App\Domain\Properties\Enums\PropertyRole;
use App\Models\Property;
use App\Models\PropertyMembership;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PropertyMembership>
 */
class PropertyMembershipFactory extends Factory
{
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'user_id' => User::factory(),
            'role' => PropertyRole::Resident,
            'status' => 'active',
            'accepted_at' => now(),
        ];
    }

    public function role(PropertyRole $role): static
    {
        return $this->state(fn () => ['role' => $role]);
    }

    public function removed(): static
    {
        return $this->state(fn () => ['status' => 'removed', 'removed_at' => now()]);
    }
}
