<?php

namespace App\Domain\Properties\Actions;

use App\Domain\Access\PropertyAccess;
use App\Models\PropertyInvitation;
use App\Models\User;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

class RevokePropertyInvitation
{
    public function __construct(
        private readonly PropertyAccess $access,
        private readonly AuditLogger $audit,
    ) {}

    public function handle(User $actor, PropertyInvitation $invitation): void
    {
        $property = $invitation->property;
        $allowed = $this->access->canManageAccess($actor, $property)
            || ($invitation->role->isOwner() && $this->access->canInviteOwner($actor, $property));

        if (! $allowed) {
            throw new AuthorizationException('Alleen een eigenaar kan uitnodigingen intrekken.');
        }

        if ($invitation->accepted_at !== null || $invitation->revoked_at !== null) {
            throw ValidationException::withMessages(['invitation' => 'Deze uitnodiging is niet meer open.']);
        }

        $invitation->revoked_at = now();
        $invitation->save();

        $this->audit->record(AuditEvent::PROPERTY_INVITATION_REVOKED, $actor, null, $invitation, ['property_id' => $invitation->property_id]);
    }
}
