<?php

namespace App\Domain\Marketing\Enums;

/** Activity of a company asking for a demo (PRD §1.2, first niches). */
enum Sector: string
{
    case Heating = 'heating';
    case Solar = 'solar';
    case Ventilation = 'ventilation';
    case Electrical = 'electrical';
    case Charging = 'charging';
    case Renovation = 'renovation';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Heating => 'Verwarming en warmtepompen',
            self::Solar => 'Zonnepanelen en batterijen',
            self::Ventilation => 'Ventilatie',
            self::Electrical => 'Elektrische installaties',
            self::Charging => 'Laadpalen',
            self::Renovation => 'Renovatie',
            self::Other => 'Iets anders',
        };
    }
}
