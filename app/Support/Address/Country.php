<?php

namespace App\Support\Address;

use Illuminate\Support\Str;

/**
 * Countries with address validation (Sprint 3 assumption: Benelux; ADR 0007).
 * Normalization and format checks only: no lookup in an external address register.
 */
enum Country: string
{
    case Belgium = 'BE';
    case Netherlands = 'NL';
    case Luxembourg = 'LU';

    public function label(): string
    {
        return match ($this) {
            self::Belgium => 'België',
            self::Netherlands => 'Nederland',
            self::Luxembourg => 'Luxemburg',
        };
    }

    /** "9000" (BE), "1234 AB" (NL), "1234" (LU; "L-1234" is accepted). */
    public function postalCodePattern(): string
    {
        return match ($this) {
            self::Belgium => '/^[1-9][0-9]{3}$/',
            self::Netherlands => '/^[1-9][0-9]{3} [A-Z]{2}$/',
            self::Luxembourg => '/^[0-9]{4}$/',
        };
    }

    public function postalCodeExample(): string
    {
        return match ($this) {
            self::Belgium => '9000',
            self::Netherlands => '1234 AB',
            self::Luxembourg => '1234',
        };
    }

    public function normalizePostalCode(string $postalCode): string
    {
        $value = Str::upper(trim($postalCode));

        return match ($this) {
            self::Netherlands => (string) preg_replace('/^([0-9]{4})\s*([A-Z]{2})$/', '$1 $2', $value),
            self::Luxembourg => (string) preg_replace('/^L-?/', '', $value),
            self::Belgium => (string) preg_replace('/^B-?/', '', $value),
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $country) => ['value' => $country->value, 'label' => $country->label()], self::cases());
    }
}
