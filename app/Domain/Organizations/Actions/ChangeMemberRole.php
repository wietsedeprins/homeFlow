<?php

namespace App\Domain\Organizations\Actions;

use App\Domain\Organizations\Enums\OrganizationRole;
use App\Models\OrganizationMember;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

class ChangeMemberRole
{
    use GuardsLastOwner;

    public function __construct(private readonly AuditLogger $audit) {}

    public function handle(OrganizationMember $actor, OrganizationMember $member, OrganizationRole $role): OrganizationMember
    {
        if (
            ! $actor->isActive()
            || ! $member->isActive()
            || $member->organization_id !== $actor->organization_id
            || ! $actor->role->canAssign($member->role)
            || ! $actor->role->canAssign($role)
        ) {
            throw new AuthorizationException('Je mag de rol van dit lid niet wijzigen.');
        }

        if ($member->role === $role) {
            return $member;
        }

        return DB::transaction(function () use ($actor, $member, $role) {
            if ($role !== OrganizationRole::Owner) {
                $this->ensureAnotherOwnerRemains($member);
            }

            $from = $member->role;
            $member->role = $role;
            $member->save();

            $this->audit->record(
                AuditEvent::MEMBER_ROLE_CHANGED,
                $actor->user,
                $actor->organization,
                $member,
                ['user_id' => $member->user_id, 'from' => $from->value, 'to' => $role->value],
            );

            return $member;
        });
    }
}
