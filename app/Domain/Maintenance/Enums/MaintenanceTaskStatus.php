<?php

namespace App\Domain\Maintenance\Enums;

enum MaintenanceTaskStatus: string
{
    case Planned = 'planned';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Planned => 'Gepland',
            self::Completed => 'Uitgevoerd',
            self::Cancelled => 'Geannuleerd',
        };
    }
}
