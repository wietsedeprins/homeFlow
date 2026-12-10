<?php

namespace App\Domain\Organizations\Actions;

use App\Models\OrganizationInvitation;
use App\Models\OrganizationMember;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

class RevokeInvitation
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function handle(OrganizationMember $actor, OrganizationInvitation $invitation): void
    {
        if (
            ! $actor->isActive()
            || $invitation->organization_id !== $actor->organization_id
            || ! $actor->role->canAssign($invitation->role)
        ) {
            throw new AuthorizationException('Je mag deze uitnodiging niet intrekken.');
        }

        if ($invitation->accepted_at !== null || $invitation->revoked_at !== null) {
            throw ValidationException::withMessages(['invitation' => 'Deze uitnodiging is niet meer open.']);
        }

        $invitation->revoked_at = now();
        $invitation->save();

        $this->audit->record(AuditEvent::INVITATION_REVOKED, $actor->user, $actor->organization, $invitation);
    }
}
