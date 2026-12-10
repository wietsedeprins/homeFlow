<?php

namespace Database\Factories;

use App\Domain\Properties\Enums\PropertyRole;
use App\Models\Property;
use App\Models\PropertyInvitation;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<PropertyInvitation>
 */
class PropertyInvitationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'email' => fake()->unique()->safeEmail(),
            'role' => PropertyRole::Family,
            'token_hash' => PropertyInvitation::hashToken(Str::random(64)),
            'expires_at' => now()->addHours(72),
        ];
    }

    public function withToken(string $plainToken): static
    {
        return $this->state(fn () => ['token_hash' => PropertyInvitation::hashToken($plainToken)]);
    }
}
