<?php

namespace App\Http\Controllers\Properties;

use App\Domain\Properties\Actions\EndOwnership;
use App\Domain\Properties\Actions\InvitePropertyPerson;
use App\Domain\Properties\Actions\RemovePropertyMember;
use App\Domain\Properties\Actions\RevokePropertyInvitation;
use App\Http\Controllers\Controller;
use App\Http\Requests\Properties\InvitePropertyPersonRequest;
use App\Models\Property;
use App\Models\PropertyInvitation;
use App\Models\PropertyMembership;
use App\Models\PropertyOwnership;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Co-owners and members of a property. Child records are bound with scoped bindings, so a
 * record of another property yields 404.
 */
class PropertyPeopleController extends Controller
{
    public function invite(InvitePropertyPersonRequest $request, Property $property, InvitePropertyPerson $invite): RedirectResponse
    {
        // The steward organization of a property without owner may invite the first owner (ADR 0007).
        Gate::authorize($request->role()->isOwner() ? 'inviteOwner' : 'manageAccess', $property);

        $invitation = $invite->handle($this->user($request), $property, $request->string('email')->toString(), $request->role());

        return back()->with('success', "Uitnodiging verstuurd naar {$invitation->email}.");
    }

    public function revokeInvitation(Request $request, Property $property, PropertyInvitation $invitation, RevokePropertyInvitation $revoke): RedirectResponse
    {
        Gate::authorize($invitation->role->isOwner() ? 'inviteOwner' : 'manageAccess', $property);

        $revoke->handle($this->user($request), $invitation);

        return back()->with('success', "De uitnodiging voor {$invitation->email} is ingetrokken.");
    }

    public function removeOwner(Request $request, Property $property, PropertyOwnership $ownership, EndOwnership $end): RedirectResponse
    {
        Gate::authorize('manageAccess', $property);
        abort_unless($ownership->isCurrent(), 404);

        $end->handle($this->user($request), $ownership);

        return back()->with('success', "{$ownership->user->name} is geen eigenaar meer.");
    }

    public function removeMember(Request $request, Property $property, PropertyMembership $membership, RemovePropertyMember $remove): RedirectResponse
    {
        Gate::authorize('manageAccess', $property);
        abort_unless($membership->isActive(), 404);

        $remove->handle($this->user($request), $membership);

        return back()->with('success', "{$membership->user->name} heeft geen toegang meer.");
    }

    /** An owner steps down or a member leaves. */
    public function leave(Request $request, Property $property, EndOwnership $end, RemovePropertyMember $remove): RedirectResponse
    {
        Gate::authorize('view', $property);
        $user = $this->user($request);

        $ownership = $property->currentOwnerships()->where('user_id', $user->id)->first();
        $membership = $property->memberships()->active()->where('user_id', $user->id)->first();

        if ($ownership !== null) {
            $end->handle($user, $ownership);
        } elseif ($membership !== null) {
            $remove->handle($user, $membership);
        } else {
            // Organization access is ended by the owner, not by the organization.
            abort(403);
        }

        return redirect()->route('properties.index')->with('success', "Je hebt geen toegang meer tot {$property->name}.");
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
