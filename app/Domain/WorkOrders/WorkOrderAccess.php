<?php

namespace App\Domain\WorkOrders;

use App\Domain\Access\Enums\AccessPermission;
use App\Domain\Access\PropertyAccess;
use App\Domain\Billing\Entitlements;
use App\Domain\Organizations\Enums\OrganizationPermission;
use App\Domain\Organizations\OrganizationContext;
use App\Domain\Properties\Enums\PropertyStatus;
use App\Models\OrganizationMember;
use App\Models\Property;
use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Database\Eloquent\Builder;

/**
 * Who may see or work on a work order (ADR 0012). Everything is re-read on every request.
 *
 * - The organization of the work order, while it still has an active grant on the property:
 *   - roles with work_orders.view see all its work orders; work_orders.manage (owner, admin,
 *     manager) creates, changes, assigns and cancels them, and needs an Edit grant;
 *   - the assigned member (usually a technician) sees that work order only and, with an Edit
 *     grant, works on it (start, notes, photos, complete) while it is open.
 * - Owners and members of the property see the work orders on it (without the internal log).
 *
 * A work order never gives access to the property itself (CLAUDE.md, rule 10).
 */
class WorkOrderAccess
{
    public function __construct(
        private readonly PropertyAccess $access,
        private readonly OrganizationContext $context,
        private readonly Entitlements $entitlements,
    ) {}

    /** The user's current membership, if it is in the organization of the work order. */
    public function membership(User $user, WorkOrder $workOrder): ?OrganizationMember
    {
        $membership = $this->context->resolve($user);

        return $membership !== null && $membership->organization_id === $workOrder->organization_id ? $membership : null;
    }

    /** A member of the organization who may see all its work orders, while it sees the property. */
    public function isCompanyViewer(User $user, WorkOrder $workOrder): bool
    {
        $membership = $this->membership($user, $workOrder);

        return $membership !== null
            && $membership->role->can(OrganizationPermission::ViewWorkOrders)
            && $this->access->viewingOrganization($user, $workOrder->property)?->id === $workOrder->organization_id;
    }

    /** The assigned member, working in the organization of the work order, while it has a grant. */
    public function isAssignee(User $user, WorkOrder $workOrder): bool
    {
        return $workOrder->assigned_to_user_id === $user->id
            && $this->membership($user, $workOrder) !== null
            && $this->access->grantOf($workOrder->organization, $workOrder->property) !== null;
    }

    /** Owners and members of the property. */
    public function isHousehold(User $user, WorkOrder $workOrder): bool
    {
        return $this->access->isOwner($user, $workOrder->property) || $this->access->isMember($user, $workOrder->property);
    }

    /** The company sees the full work order, including its internal log. */
    public function seesAsCompany(User $user, WorkOrder $workOrder): bool
    {
        return $this->isCompanyViewer($user, $workOrder) || $this->isAssignee($user, $workOrder);
    }

    public function canView(User $user, WorkOrder $workOrder): bool
    {
        return $this->seesAsCompany($user, $workOrder) || $this->isHousehold($user, $workOrder);
    }

    /** Create work orders on this property for the current organization. */
    public function canCreate(User $user, Property $property): bool
    {
        $membership = $this->context->resolve($user);

        return $membership !== null
            && $membership->role->can(OrganizationPermission::ManageWorkOrders)
            && $this->access->organizationCanEdit($user, $property);
    }

    /** Change, assign, schedule and cancel. */
    public function canManage(User $user, WorkOrder $workOrder): bool
    {
        return $this->membership($user, $workOrder) !== null && $this->canCreate($user, $workOrder->property);
    }

    /** Start, add notes and photos, complete: managers and the assignee, with an Edit grant. */
    public function canWork(User $user, WorkOrder $workOrder): bool
    {
        if ($this->canManage($user, $workOrder)) {
            return true;
        }

        return $this->isAssignee($user, $workOrder)
            && ($this->access->grantOf($workOrder->organization, $workOrder->property)?->permission->allows(AccessPermission::Edit) ?? false)
            && $this->entitlements->allowsChanges($workOrder->organization);
    }

    /**
     * The work orders a member sees in the organization's list: all of them for roles with
     * work_orders.view, otherwise only those assigned to the member. Only properties the
     * organization still has an active grant on, and that are not archived.
     *
     * @return Builder<WorkOrder>
     */
    public function visibleFor(OrganizationMember $membership): Builder
    {
        $query = WorkOrder::query()
            ->where('organization_id', $membership->organization_id)
            ->whereHas('property', fn (Builder $property) => $property
                ->where('status', PropertyStatus::Active)
                ->whereHas('accessGrants', fn (Builder $grants) => $grants
                    ->where('grantee_organization_id', $membership->organization_id)
                    ->whereNotNull('accepted_at')
                    ->whereNull('revoked_at')
                    ->where(fn (Builder $q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))));

        if (! $membership->isActive()) {
            return $query->whereRaw('false');
        }

        return $membership->role->can(OrganizationPermission::ViewWorkOrders)
            ? $query
            : $query->where('assigned_to_user_id', $membership->user_id);
    }

    /**
     * The work orders on a property that the user sees on the property page: all of them for
     * owners and members, those of the current organization for company viewers.
     *
     * @return Builder<WorkOrder>
     */
    public function onProperty(User $user, Property $property): Builder
    {
        $query = WorkOrder::query()->where('property_id', $property->id);

        if ($this->access->isOwner($user, $property) || $this->access->isMember($user, $property)) {
            return $query;
        }

        $membership = $this->context->resolve($user);
        $organization = $this->access->viewingOrganization($user, $property);

        if ($membership === null || $organization === null || ! $membership->role->can(OrganizationPermission::ViewWorkOrders)) {
            return $query->whereRaw('false');
        }

        return $query->where('organization_id', $organization->id);
    }
}
