<?php

namespace App\Policies;

use App\Models\OrganizationInvitation;
use App\Models\User;

class OrganizationInvitationPolicy
{
    public function delete(User $user, OrganizationInvitation $invitation): bool
    {
        $actor = $user->activeMembershipIn($invitation->organization_id);

        return $actor !== null && $actor->role->canAssign($invitation->role);
    }
}
