<?php

namespace App\Policies;

use App\Models\OrganizationMember;
use App\Models\User;

class OrganizationMemberPolicy
{
    /** Change the role of, or remove, another member. */
    public function update(User $user, OrganizationMember $member): bool
    {
        $actor = $user->activeMembershipIn($member->organization_id);

        return $actor !== null
            && $member->isActive()
            && $actor->role->canAssign($member->role);
    }

    public function delete(User $user, OrganizationMember $member): bool
    {
        return $member->user_id !== $user->id && $this->update($user, $member);
    }
}
