<?php

namespace App\Domain\Documents;

use App\Domain\Access\PropertyAccess;
use App\Domain\Documents\Enums\DocumentVisibility;
use App\Domain\WorkOrders\WorkOrderAccess;
use App\Models\Document;
use App\Models\Property;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Which documents of a property a user sees (ADR 0009). On top of seeing the property:
 *
 * - "all": everyone who sees the property;
 * - "owners": owners, plus the organization that uploaded it while it still sees the property.
 *
 * The member assigned to a work order also sees the documents of that work order (photos, reports)
 * that are visible to everyone or were added by the organization, without seeing the property
 * itself (ADR 0012).
 *
 * Purged documents (file removed) are never shown or served; their metadata stays for the audit.
 */
class DocumentAccess
{
    public function __construct(
        private readonly PropertyAccess $access,
        private readonly WorkOrderAccess $workOrders,
    ) {}

    public function canView(User $user, Document $document): bool
    {
        if ($document->isPurged()) {
            return false;
        }

        if (! $this->access->canView($user, $document->property)) {
            return $this->viaWorkOrder($user, $document);
        }

        if ($document->visibility === DocumentVisibility::All || $this->access->isOwner($user, $document->property)) {
            return true;
        }

        $organization = $this->access->viewingOrganization($user, $document->property);

        return $organization !== null && $document->uploaded_by_organization_id === $organization->id;
    }

    /** Documents of a work order, for its assignee, who does not see the property itself. */
    private function viaWorkOrder(User $user, Document $document): bool
    {
        $workOrder = $document->workOrder;

        if ($workOrder === null || ! $this->workOrders->isAssignee($user, $workOrder)) {
            return false;
        }

        return $document->visibility === DocumentVisibility::All
            || $document->uploaded_by_organization_id === $workOrder->organization_id;
    }

    /**
     * The documents of the property that the user sees. Assumes the caller already checked that
     * the user may view the property.
     *
     * @return Builder<Document>
     */
    public function visible(User $user, Property $property): Builder
    {
        $builder = Document::query()->where('property_id', $property->id)->whereNull('purged_at');

        if ($this->access->isOwner($user, $property)) {
            return $builder;
        }

        $organization = $this->access->viewingOrganization($user, $property);

        return $builder->where(fn (Builder $q) => $q
            ->where('visibility', DocumentVisibility::All->value)
            ->when($organization !== null, fn (Builder $own) => $own->orWhere('uploaded_by_organization_id', $organization?->id)));
    }
}
