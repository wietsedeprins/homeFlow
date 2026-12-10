<?php

namespace App\Http\Controllers\Organizations;

use App\Domain\Organizations\Actions\InviteMember;
use App\Domain\Organizations\Actions\RevokeInvitation;
use App\Http\Controllers\Controller;
use App\Http\Requests\Organizations\InviteMemberRequest;
use App\Models\OrganizationInvitation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class InvitationController extends Controller
{
    use ResolvesCurrentMembership;

    public function store(InviteMemberRequest $request, InviteMember $invite): RedirectResponse
    {
        $actor = $this->currentMembership($request);
        abort_unless($actor->role->canAssign($request->role()), 403);

        $invitation = $invite->handle($actor, $request->string('email')->toString(), $request->role());

        return back()->with('success', "Uitnodiging verstuurd naar {$invitation->email}.");
    }

    public function destroy(Request $request, OrganizationInvitation $invitation, RevokeInvitation $revoke): RedirectResponse
    {
        $actor = $this->currentMembership($request);
        abort_unless($invitation->organization_id === $actor->organization_id, 404);
        Gate::authorize('delete', $invitation);

        $revoke->handle($actor, $invitation);

        return back()->with('success', "De uitnodiging voor {$invitation->email} is ingetrokken.");
    }
}
