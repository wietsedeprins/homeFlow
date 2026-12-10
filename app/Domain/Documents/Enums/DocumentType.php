<?php

namespace App\Domain\Documents\Enums;

/** What kind of document it is. Only a label for finding documents back; no rules depend on it. */
enum DocumentType: string
{
    case Invoice = 'invoice';
    case Quote = 'quote';
    case Warranty = 'warranty';
    case Certificate = 'certificate';
    case Manual = 'manual';
    case Photo = 'photo';
    case Plan = 'plan';
    case Contract = 'contract';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Invoice => 'Factuur',
            self::Quote => 'Offerte',
            self::Warranty => 'Garantiebewijs',
            self::Certificate => 'Attest of keuringsverslag',
            self::Manual => 'Handleiding',
            self::Photo => 'Foto',
            self::Plan => 'Plan',
            self::Contract => 'Contract',
            self::Other => 'Ander document',
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $type) => ['value' => $type->value, 'label' => $type->label()], self::cases());
    }
}
