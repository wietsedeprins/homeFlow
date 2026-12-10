<?php

namespace App\Domain\Billing\Enums;

use Illuminate\Support\Carbon;

enum BillingInterval: string
{
    case Month = 'month';
    case Year = 'year';

    public function label(): string
    {
        return match ($this) {
            self::Month => 'per maand',
            self::Year => 'per jaar',
        };
    }

    /** Mollie interval notation. */
    public function providerInterval(): string
    {
        return match ($this) {
            self::Month => '1 month',
            self::Year => '12 months',
        };
    }

    public function addTo(Carbon $moment): Carbon
    {
        return match ($this) {
            self::Month => $moment->copy()->addMonthNoOverflow(),
            self::Year => $moment->copy()->addYearNoOverflow(),
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $interval) => ['value' => $interval->value, 'label' => $interval->label()], self::cases());
    }
}
