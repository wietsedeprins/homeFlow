<?php

namespace App\Http\Controllers\Organizations;

use App\Domain\Organizations\Actions\ChangeMemberRole;
use App\Domain\Organizations\Actions\RemoveMember;
use App\Domain\Organizations\Enums\MembershipStatus;
use App\Domain\Organizations\Enums\OrganizationRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Organizations\UpdateMemberRoleRequest;
use App\Models\OrganizationInvitation;
use App\Models\OrganizationMember;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class MemberController extends Controller
{
    use ResolvesCurrentMembership;

    public function index(Request $request): Response
    {
        $actor = $this->currentMembership($request);
        $canManage = $actor->role->canManageMembers();

        $members = OrganizationMember::query()
            ->where('organization_id', $actor->organization_id)
            ->where('status', MembershipStatus::Active)
            ->with('user')
            ->get()
            ->sortBy(fn (OrganizationMember $member) => $member->user->name, SORT_NATURAL | SORT_FLAG_CASE)
            ->map(fn (OrganizationMember $member) => [
                'id' => $member->id,
                'name' => $member->user->name,
                // Data minimisation: only member managers see colleagues' e-mail addresses.
                'email' => $canManage || $member->id === $actor->id ? $member->user->email : null,
                'role' => $member->role->value,
                'roleLabel' => $member->role->label(),
                'isYou' => $member->id === $actor->id,
                'can' => [
                    'update' => $member->id !== $actor->id && $actor->role->canAssign($member->role),
                    'remove' => $member->id !== $actor->id && $actor->role->canAssign($member->role),
                ],
            ])
            ->values();

        $invitations = ! $canManage ? [] : OrganizationInvitation::query()
            ->where('organization_id', $actor->organization_id)
            ->open()
            ->latest()
            ->get()
            ->map(fn (OrganizationInvitation $invitation) => [
                'id' => $invitation->id,
                'email' => $invitation->email,
                'roleLabel' => $invitation->role->label(),
                'expiresAt' => $invitation->expires_at->toIso8601String(),
                'isExpired' => $invitation->isExpired(),
                'can' => ['revoke' => $actor->role->canAssign($invitation->role)],
            ])
            ->values()
            ->all();

        return Inertia::render('Organizations/Members', [
            'members' => $members,
            'invitations' => $invitations,
            'canManage' => $canManage,
            'assignableRoles' => array_map(
                fn (OrganizationRole $role) => ['value' => $role->value, 'label' => $role->label()],
                $actor->role->assignableRoles(),
            ),
            'invitationExpireHours' => config()->integer('homeflow.invitations.expire_hours'),
        ]);
    }

    public function update(UpdateMemberRoleRequest $request, OrganizationMember $member, ChangeMemberRole $changeRole): RedirectResponse
    {
        $actor = $this->scopedToCurrentOrganization($request, $member);
        Gate::authorize('update', $member);

        $changeRole->handle($actor, $member, $request->role());

        return back()->with('success', "De rol van {$member->user->name} is gewijzigd naar {$member->role->label()}.");
    }

    public function destroy(Request $request, OrganizationMember $member, RemoveMember $remove): RedirectResponse
    {
        $actor = $this->scopedToCurrentOrganization($request, $member);
        Gate::authorize('delete', $member);

        $remove->handle($actor, $member);

        return back()->with('success', "{$member->user->name} is verwijderd uit de organisatie.");
    }

    /** Members of other organizations are reported as not found (no IDOR, no existence leak). */
    private function scopedToCurrentOrganization(Request $request, OrganizationMember $member): OrganizationMember
    {
        $actor = $this->currentMembership($request);
        abort_unless($member->organization_id === $actor->organization_id && $member->isActive(), 404);

        return $actor;
    }
}
