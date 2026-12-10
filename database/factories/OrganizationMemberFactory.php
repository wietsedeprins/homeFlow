<?php

namespace Database\Factories;

use App\Domain\Organizations\Enums\OrganizationRole;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OrganizationMember>
 */
class OrganizationMemberFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'user_id' => User::factory(),
            'role' => OrganizationRole::Viewer,
            'status' => 'active',
            'accepted_at' => now(),
        ];
    }

    public function role(OrganizationRole $role): static
    {
        return $this->state(fn () => ['role' => $role]);
    }

    public function removed(): static
    {
        return $this->state(fn () => ['status' => 'removed', 'removed_at' => now()]);
    }
}
