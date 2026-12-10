<?php

namespace App\Policies;

use App\Models\Organization;
use App\Models\User;

class OrganizationPolicy
{
    public function view(User $user, Organization $organization): bool
    {
        return $user->activeMembershipIn($organization) !== null;
    }

    public function update(User $user, Organization $organization): bool
    {
        return $user->activeMembershipIn($organization)?->role->canUpdateOrganization() ?? false;
    }

    public function manageMembers(User $user, Organization $organization): bool
    {
        return $user->activeMembershipIn($organization)?->role->canManageMembers() ?? false;
    }
}
