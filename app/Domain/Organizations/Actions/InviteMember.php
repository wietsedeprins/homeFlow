<?php

namespace App\Domain\Organizations\Actions;

use App\Domain\Billing\Entitlements;
use App\Domain\Billing\Enums\PlanLimit;
use App\Domain\Organizations\Enums\MembershipStatus;
use App\Domain\Organizations\Enums\OrganizationRole;
use App\Domain\Organizations\Notifications\OrganizationInvitationNotification;
use App\Models\OrganizationInvitation;
use App\Models\OrganizationMember;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class InviteMember
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly Entitlements $entitlements,
    ) {}

    /**
     * Invite an e-mail address to the actor's organization. An earlier open invitation for the
     * same address is revoked, so only the newest link works.
     */
    public function handle(OrganizationMember $actor, string $email, OrganizationRole $role): OrganizationInvitation
    {
        if (! $actor->isActive() || ! $actor->role->canAssign($role)) {
            throw new AuthorizationException('Je mag deze rol niet toekennen.');
        }

        $email = Str::lower(trim($email));
        $organization = $actor->organization;

        $alreadyMember = OrganizationMember::query()
            ->where('organization_id', $organization->id)
            ->where('status', MembershipStatus::Active)
            ->whereHas('user', fn ($query) => $query->whereRaw('lower(email) = ?', [$email]))
            ->exists();

        if ($alreadyMember) {
            throw ValidationException::withMessages(['email' => 'Deze persoon is al lid van de organisatie.']);
        }

        $plainToken = Str::random(64);

        $invitation = DB::transaction(function () use ($actor, $organization, $email, $role, $plainToken) {
            $previous = OrganizationInvitation::query()
                ->where('organization_id', $organization->id)
                ->whereRaw('lower(email) = ?', [$email])
                ->open()
                ->lockForUpdate()
                ->get();

            foreach ($previous as $old) {
                $old->revoked_at = now();
                $old->save();
                $this->audit->record(AuditEvent::INVITATION_REVOKED, $actor->user, $organization, $old, ['reason' => 'superseded']);
            }

            // The superseded invitation no longer counts; the new one does (ADR 0014).
            $this->entitlements->ensureWithinLimit($organization, PlanLimit::Members);

            $invitation = new OrganizationInvitation;
            $invitation->organization_id = $organization->id;
            $invitation->email = $email;
            $invitation->role = $role;
            $invitation->token_hash = OrganizationInvitation::hashToken($plainToken);
            $invitation->invited_by_user_id = $actor->user_id;
            $invitation->expires_at = now()->addHours(config()->integer('homeflow.invitations.expire_hours'));
            $invitation->save();

            $this->audit->record(AuditEvent::INVITATION_CREATED, $actor->user, $organization, $invitation, ['role' => $role->value]);

            return $invitation;
        });

        Notification::route('mail', $email)
            ->notify(new OrganizationInvitationNotification($invitation, $plainToken));

        return $invitation;
    }
}
