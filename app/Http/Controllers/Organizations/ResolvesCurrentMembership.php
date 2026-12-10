<?php

namespace App\Http\Controllers\Organizations;

use App\Domain\Organizations\OrganizationContext;
use App\Models\OrganizationMember;
use App\Models\User;
use Illuminate\Http\Request;

trait ResolvesCurrentMembership
{
    /** The signed-in user's active membership in the current organization (routes use the "organization" middleware). */
    protected function currentMembership(Request $request): OrganizationMember
    {
        $user = $request->user();
        $membership = $user instanceof User ? app(OrganizationContext::class)->resolve($user) : null;

        abort_if($membership === null, 403);

        return $membership;
    }

    protected function currentUser(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
