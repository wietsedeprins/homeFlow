<?php

namespace App\Domain\Properties\Enums;

enum PropertyType: string
{
    case House = 'house';
    case Apartment = 'apartment';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::House => 'Huis',
            self::Apartment => 'Appartement',
            self::Other => 'Ander gebouw',
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $type) => ['value' => $type->value, 'label' => $type->label()], self::cases());
    }
}
