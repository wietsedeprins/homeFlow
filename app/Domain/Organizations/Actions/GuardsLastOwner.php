<?php

namespace App\Domain\Organizations\Actions;

use App\Domain\Organizations\Enums\MembershipStatus;
use App\Domain\Organizations\Enums\OrganizationRole;
use App\Models\OrganizationMember;
use Illuminate\Validation\ValidationException;

/**
 * An organization must always keep at least one active owner.
 */
trait GuardsLastOwner
{
    /** Call inside a transaction: locks the owner rows so concurrent changes cannot both pass. */
    private function ensureAnotherOwnerRemains(OrganizationMember $member): void
    {
        if ($member->role !== OrganizationRole::Owner) {
            return;
        }

        $otherOwners = OrganizationMember::query()
            ->where('organization_id', $member->organization_id)
            ->where('role', OrganizationRole::Owner)
            ->where('status', MembershipStatus::Active)
            ->lockForUpdate()
            ->get()
            ->reject(fn (OrganizationMember $owner) => $owner->id === $member->id);

        if ($otherOwners->isEmpty()) {
            throw ValidationException::withMessages([
                'member' => 'Een organisatie heeft altijd minstens één eigenaar nodig. Maak eerst iemand anders eigenaar.',
            ]);
        }
    }
}
