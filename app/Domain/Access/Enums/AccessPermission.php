<?php

namespace App\Domain\Access\Enums;

/**
 * What an organization may do with a shared property (product decision, Sprint 2).
 */
enum AccessPermission: string
{
    case View = 'view';
    case Edit = 'edit';

    public function label(): string
    {
        return match ($this) {
            self::View => 'Bekijken',
            self::Edit => 'Bewerken',
        };
    }

    public function allows(self $needed): bool
    {
        return $this === self::Edit || $needed === self::View;
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $permission) => ['value' => $permission->value, 'label' => $permission->label()], self::cases());
    }
}
