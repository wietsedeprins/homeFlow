<?php

namespace App\Domain\Organizations\Actions;

use App\Domain\Organizations\Enums\MembershipStatus;
use App\Models\OrganizationMember;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

class RemoveMember
{
    use GuardsLastOwner;

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Remove a member. Access ends on their next request; the record is kept for history.
     */
    public function handle(OrganizationMember $actor, OrganizationMember $member): void
    {
        if (
            ! $actor->isActive()
            || ! $member->isActive()
            || $member->organization_id !== $actor->organization_id
            || $member->id === $actor->id
            || ! $actor->role->canAssign($member->role)
        ) {
            throw new AuthorizationException('Je mag dit lid niet verwijderen.');
        }

        DB::transaction(function () use ($actor, $member) {
            $this->ensureAnotherOwnerRemains($member);

            $member->status = MembershipStatus::Removed;
            $member->removed_at = now();
            $member->save();

            $this->audit->record(
                AuditEvent::MEMBER_REMOVED,
                $actor->user,
                $actor->organization,
                $member,
                ['user_id' => $member->user_id, 'role' => $member->role->value],
            );
        });
    }
}
