<?php

namespace App\Domain\Properties\Actions;

use App\Domain\Access\PropertyAccess;
use App\Domain\Properties\Enums\MembershipStatus;
use App\Models\PropertyMembership;
use App\Models\User;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

class RemovePropertyMember
{
    public function __construct(
        private readonly PropertyAccess $access,
        private readonly AuditLogger $audit,
    ) {}

    /** An owner removes a member, or a member leaves. Access stops on the next request. */
    public function handle(User $actor, PropertyMembership $membership): void
    {
        $leaving = $membership->user_id === $actor->id;

        if (! $leaving && ! $this->access->canManageAccess($actor, $membership->property)) {
            throw new AuthorizationException('Alleen een eigenaar kan bewoners verwijderen.');
        }

        if (! $membership->isActive()) {
            throw ValidationException::withMessages(['member' => 'Deze persoon heeft geen toegang meer.']);
        }

        $membership->status = MembershipStatus::Removed;
        $membership->removed_at = now();
        $membership->removed_by_user_id = $actor->id;
        $membership->save();

        $this->audit->record(AuditEvent::PROPERTY_MEMBER_REMOVED, $actor, null, $membership, [
            'property_id' => $membership->property_id,
            'user_id' => $membership->user_id,
            'self' => $leaving,
        ]);
    }
}
