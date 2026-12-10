<?php

namespace Database\Factories;

use App\Domain\Access\Enums\AccessPermission;
use App\Models\Organization;
use App\Models\Property;
use App\Models\PropertyAccessGrant;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Defaults to an accepted, active grant. Use pending() for an open invitation.
 *
 * @extends Factory<PropertyAccessGrant>
 */
class PropertyAccessGrantFactory extends Factory
{
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'grantee_organization_id' => Organization::factory(),
            'invited_email' => fake()->unique()->safeEmail(),
            'token_hash' => PropertyAccessGrant::hashToken(Str::random(64)),
            'invitation_expires_at' => now()->addHours(72),
            'scope_type' => 'property',
            'permission' => AccessPermission::View,
            'accepted_at' => now(),
        ];
    }

    public function edit(): static
    {
        return $this->state(fn () => ['permission' => AccessPermission::Edit]);
    }

    public function pending(): static
    {
        return $this->state(fn () => ['grantee_organization_id' => null, 'accepted_at' => null]);
    }

    public function revoked(): static
    {
        return $this->state(fn () => ['revoked_at' => now()]);
    }

    public function expired(): static
    {
        return $this->state(fn () => ['expires_at' => now()->subMinute()]);
    }

    public function withToken(string $plainToken): static
    {
        return $this->state(fn () => ['token_hash' => PropertyAccessGrant::hashToken($plainToken)]);
    }
}
