<?php

namespace App\Domain\Properties\Enums;

/**
 * A person's relation to a property. Owners have equal rights (product decision, Sprint 2);
 * family members, residents and tenants are members with read access.
 */
enum PropertyRole: string
{
    case Owner = 'owner';
    case Family = 'family';
    case Resident = 'resident';
    case Tenant = 'tenant';

    public function label(): string
    {
        return match ($this) {
            self::Owner => 'Eigenaar',
            self::Family => 'Gezinslid',
            self::Resident => 'Bewoner',
            self::Tenant => 'Huurder',
        };
    }

    public function isOwner(): bool
    {
        return $this === self::Owner;
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $role) => ['value' => $role->value, 'label' => $role->label()], self::cases());
    }
}
