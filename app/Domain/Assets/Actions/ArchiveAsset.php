<?php

namespace App\Domain\Assets\Actions;

use App\Domain\Access\PropertyAccess;
use App\Models\Asset;
use App\Models\User;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;

/**
 * Archive (replaced or removed) or restore an installation. The status is kept, so a restored
 * installation is again "in use" or "out of service" as before. Authorization: AssetPolicy.
 */
class ArchiveAsset
{
    public function __construct(
        private readonly PropertyAccess $access,
        private readonly AuditLogger $audit,
    ) {}

    public function archive(User $actor, Asset $asset): void
    {
        if ($asset->isArchived()) {
            return;
        }

        $asset->archived_at = now();
        $asset->save();

        $this->audit->record(AuditEvent::ASSET_ARCHIVED, $actor, $this->access->actingOrganization($actor, $asset->property), $asset, ['property_id' => $asset->property_id]);
    }

    public function restore(User $actor, Asset $asset): void
    {
        if (! $asset->isArchived()) {
            return;
        }

        $asset->archived_at = null;
        $asset->save();

        $this->audit->record(AuditEvent::ASSET_RESTORED, $actor, $this->access->actingOrganization($actor, $asset->property), $asset, ['property_id' => $asset->property_id]);
    }
}
