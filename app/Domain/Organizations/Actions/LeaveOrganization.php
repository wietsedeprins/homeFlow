<?php

namespace App\Domain\Organizations\Actions;

use App\Domain\Organizations\Enums\MembershipStatus;
use App\Models\OrganizationMember;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

class LeaveOrganization
{
    use GuardsLastOwner;

    public function __construct(private readonly AuditLogger $audit) {}

    public function handle(OrganizationMember $membership): void
    {
        DB::transaction(function () use ($membership) {
            $this->ensureAnotherOwnerRemains($membership);

            $membership->status = MembershipStatus::Removed;
            $membership->removed_at = now();
            $membership->save();

            $this->audit->record(AuditEvent::MEMBER_LEFT, $membership->user, $membership->organization, $membership);
        });
    }
}
