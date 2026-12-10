<?php

namespace App\Domain\Customers\Enums;

enum CustomerType: string
{
    case Private = 'private';
    case Business = 'business';

    public function label(): string
    {
        return match ($this) {
            self::Private => 'Particulier',
            self::Business => 'Bedrijf',
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $type) => ['value' => $type->value, 'label' => $type->label()], self::cases());
    }
}
