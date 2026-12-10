<?php

namespace App\Domain\Documents\Enums;

/**
 * Who sees a document (ADR 0009). "Owners" hides it from residents and companies, except the
 * company that uploaded it.
 */
enum DocumentVisibility: string
{
    case All = 'all';
    case Owners = 'owners';

    public function label(): string
    {
        return match ($this) {
            self::All => 'Iedereen met toegang tot de woning',
            self::Owners => 'Alleen eigenaars',
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $visibility) => ['value' => $visibility->value, 'label' => $visibility->label()], self::cases());
    }
}
