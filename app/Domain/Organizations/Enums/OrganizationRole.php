<?php

namespace App\Domain\Organizations\Enums;

/**
 * Basic organization roles (PRD §3.1). The full permission model follows in Sprint 2;
 * until then, every capability check goes through the methods below.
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

    /** Owners and admins manage members and invitations (product decision, Sprint 1). */
    public function canManageMembers(): bool
    {
        return in_array($this, [self::Owner, self::Admin], true);
    }

    public function canUpdateOrganization(): bool
    {
        return in_array($this, [self::Owner, self::Admin], true);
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
