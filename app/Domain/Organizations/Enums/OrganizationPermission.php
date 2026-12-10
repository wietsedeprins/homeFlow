<?php

namespace App\Domain\Organizations\Enums;

/**
 * What a member of an organization may do, independent of any specific record.
 * Record-level rules (which property, which grant) are checked on top of this.
 * The role → permission mapping lives in OrganizationRole::permissions() (docs/PERMISSIONS.md).
 */
enum OrganizationPermission: string
{
    case UpdateOrganization = 'organization.update';
    case ManageMembers = 'organization.manage_members';
    case AcceptPropertyAccess = 'properties.accept_access';
    case ViewSharedProperties = 'properties.view_shared';
    case EditSharedProperties = 'properties.edit_shared';
    /** Register a property for a customer, and steward it while it has no owner (ADR 0007). */
    case CreateProperties = 'properties.create';
    case ViewCustomers = 'customers.view';
    case ManageCustomers = 'customers.manage';
    /** See all work orders of the organization (ADR 0012). Technicians only see their own. */
    case ViewWorkOrders = 'work_orders.view';
    /** Create, change, assign, schedule and cancel work orders (needs an Edit grant too). */
    case ManageWorkOrders = 'work_orders.manage';
    /** Choose, change and cancel the subscription, and download the export (ADR 0014). */
    case ManageBilling = 'billing.manage';
}
