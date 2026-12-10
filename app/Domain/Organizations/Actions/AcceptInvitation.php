<?php

namespace App\Domain\Organizations\Actions;

use App\Domain\Billing\Entitlements;
use App\Domain\Billing\Enums\PlanLimit;
use App\Domain\Organizations\Enums\MembershipStatus;
use App\Models\OrganizationInvitation;
use App\Models\OrganizationMember;
use App\Models\User;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AcceptInvitation
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly Entitlements $entitlements,
    ) {}

    /**
     * Accept an invitation with its plain token. The token works once, only before it expires,
     * and only for a verified account with the invited e-mail address.
     */
    public function handle(User $user, string $plainToken): OrganizationMember
    {
        return DB::transaction(function () use ($user, $plainToken) {
            $invitation = OrganizationInvitation::query()
                ->where('token_hash', OrganizationInvitation::hashToken($plainToken))
                ->lockForUpdate()
                ->first();

            if ($invitation === null || ! $invitation->isPending()) {
                throw ValidationException::withMessages(['invitation' => 'Deze uitnodiging is ongeldig, verlopen of al gebruikt.']);
            }

            if (! $user->hasVerifiedEmail() || Str::lower($user->email) !== Str::lower($invitation->email)) {
                throw ValidationException::withMessages(['invitation' => 'Deze uitnodiging is voor een ander e-mailadres.']);
            }

            $membership = OrganizationMember::query()
                ->where('organization_id', $invitation->organization_id)
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->first();

            if ($membership?->isActive()) {
                throw ValidationException::withMessages(['invitation' => 'Je bent al lid van deze organisatie.']);
            }

            // The open invitation is already counted; refuse if the plan shrank since (ADR 0014).
            $this->entitlements->ensureWithinLimit($invitation->organization, PlanLimit::Members, 0);

            // A previously removed member is reactivated, so their history stays in one record.
            $membership ??= new OrganizationMember;
            $membership->organization_id = $invitation->organization_id;
            $membership->user_id = $user->id;
            $membership->role = $invitation->role;
            $membership->status = MembershipStatus::Active;
            $membership->invited_at = $invitation->created_at;
            $membership->accepted_at = now();
            $membership->removed_at = null;
            $membership->save();

            $invitation->accepted_at = now();
            $invitation->accepted_by_user_id = $user->id;
            $invitation->save();

            $this->audit->record(
                AuditEvent::INVITATION_ACCEPTED,
                $user,
                $invitation->organization,
                $invitation,
                ['role' => $invitation->role->value],
            );

            return $membership;
        });
    }
}
