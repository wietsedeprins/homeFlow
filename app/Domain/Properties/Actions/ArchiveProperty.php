<?php

namespace App\Domain\Properties\Actions;

use App\Domain\Properties\Enums\PropertyStatus;
use App\Models\Organization;
use App\Models\Property;
use App\Models\User;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Archive or restore a property (ADR 0007). Authorization happens before this action
 * (PropertyPolicy::archive / restore). Nothing is deleted: ownerships, memberships and grants stay.
 */
class ArchiveProperty
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** $organization: the steward organization when it acts, for the audit log. */
    public function archive(User $actor, Property $property, ?Organization $organization = null): void
    {
        DB::transaction(function () use ($actor, $property, $organization) {
            $locked = Property::query()->whereKey($property->id)->lockForUpdate()->firstOrFail();

            if ($locked->isArchived()) {
                return;
            }

            $locked->status = PropertyStatus::Archived;
            $locked->archived_at = now();
            $locked->save();

            $this->audit->record(AuditEvent::PROPERTY_ARCHIVED, $actor, $organization, $locked);
        });
    }

    /** $organization: the steward organization when it acts, for the audit log. */
    public function restore(User $actor, Property $property, ?Organization $organization = null): void
    {
        DB::transaction(function () use ($actor, $property, $organization) {
            $locked = Property::query()->whereKey($property->id)->lockForUpdate()->firstOrFail();

            if (! $locked->isArchived()) {
                return;
            }

            $locked->status = PropertyStatus::Active;
            $locked->archived_at = null;
            $locked->save();

            $this->audit->record(AuditEvent::PROPERTY_RESTORED, $actor, $organization, $locked);
        });
    }
}
