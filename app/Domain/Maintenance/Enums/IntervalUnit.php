<?php

namespace App\Domain\Maintenance\Enums;

use Carbon\CarbonInterface;

/** MVP recurrence: every N months or years (ADR 0011). "Once" is a plan without an interval. */
enum IntervalUnit: string
{
    case Month = 'month';
    case Year = 'year';

    public function add(CarbonInterface $date, int $value): CarbonInterface
    {
        // 31 January + 1 month = 28/29 February, not 3 March.
        return match ($this) {
            self::Month => $date->copy()->addMonthsNoOverflow($value),
            self::Year => $date->copy()->addYearsNoOverflow($value),
        };
    }

    public function label(int $value): string
    {
        return match ($this) {
            self::Month => $value === 1 ? 'elke maand' : "elke {$value} maanden",
            self::Year => $value === 1 ? 'elk jaar' : "elke {$value} jaar",
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return [
            ['value' => '', 'label' => 'Eenmalig'],
            ['value' => self::Month->value, 'label' => 'Maanden'],
            ['value' => self::Year->value, 'label' => 'Jaar'],
        ];
    }
}
