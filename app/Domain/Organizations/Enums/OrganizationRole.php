<?php

namespace App\Domain\Organizations\Enums;

/**
 * Organization roles (PRD §3.1). Every capability check goes through permissions();
 * see docs/PERMISSIONS.md for the matrix.
 */
enum OrganizationRole: string
{
    case Owner = 'owner';
    case Admin = 'admin';
    case Manager = 'manager';
    case Technician = 'technician';
    case Viewer = 'viewer';

    public function label(): string
    {
        return match ($this) {
            self::Owner => 'Eigenaar',
            self::Admin => 'Beheerder',
            self::Manager => 'Manager',
            self::Technician => 'Technicus',
            self::Viewer => 'Alleen-lezen',
        };
    }

    /**
     * Roles that must use two-factor authentication (ADR 0016): they manage members,
     * access and billing for the whole organization.
     *
     * @return list<self>
     */
    public static function requiringTwoFactor(): array
    {
        return [self::Owner, self::Admin];
    }

    /**
     * Technicians get no property access through an organization-wide grant; they only see the
     * work orders assigned to them (ADR 0012).
     *
     * @return list<OrganizationPermission>
     */
    public function permissions(): array
    {
        return match ($this) {
            self::Owner, self::Admin => [
                OrganizationPermission::UpdateOrganization,
                OrganizationPermission::ManageMembers,
                OrganizationPermission::AcceptPropertyAccess,
                OrganizationPermission::ViewSharedProperties,
                OrganizationPermission::EditSharedProperties,
                OrganizationPermission::CreateProperties,
                OrganizationPermission::ViewCustomers,
                OrganizationPermission::ManageCustomers,
                OrganizationPermission::ViewWorkOrders,
                OrganizationPermission::ManageWorkOrders,
                OrganizationPermission::ManageBilling,
            ],
            self::Manager => [
                OrganizationPermission::ViewSharedProperties,
                OrganizationPermission::EditSharedProperties,
                OrganizationPermission::CreateProperties,
                OrganizationPermission::ViewCustomers,
                OrganizationPermission::ManageCustomers,
                OrganizationPermission::ViewWorkOrders,
                OrganizationPermission::ManageWorkOrders,
            ],
            self::Viewer => [
                OrganizationPermission::ViewSharedProperties,
                OrganizationPermission::ViewCustomers,
                OrganizationPermission::ViewWorkOrders,
            ],
            self::Technician => [],
        };
    }

    public function can(OrganizationPermission $permission): bool
    {
        return in_array($permission, $this->permissions(), true);
    }

    /** Owners and admins manage members and invitations (product decision, Sprint 1). */
    public function canManageMembers(): bool
    {
        return $this->can(OrganizationPermission::ManageMembers);
    }

    public function canUpdateOrganization(): bool
    {
        return $this->can(OrganizationPermission::UpdateOrganization);
    }

    /**
     * Whether a member with this role may give $role to someone, or change/remove
     * someone who currently has $role. Only an owner may touch the owner role.
     */
    public function canAssign(self $role): bool
    {
        if (! $this->canManageMembers()) {
            return false;
        }

        return $role !== self::Owner || $this === self::Owner;
    }

    /** @return list<self> */
    public function assignableRoles(): array
    {
        return array_values(array_filter(self::cases(), fn (self $role) => $this->canAssign($role)));
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $role) => ['value' => $role->value, 'label' => $role->label()], self::cases());
    }
}
