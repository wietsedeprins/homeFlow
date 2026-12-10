<?php

namespace App\Domain\WorkOrders\Enums;

enum WorkOrderStatus: string
{
    case New = 'new';
    case Scheduled = 'scheduled';
    case InProgress = 'in_progress';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::New => 'Nieuw',
            self::Scheduled => 'Gepland',
            self::InProgress => 'Bezig',
            self::Completed => 'Uitgevoerd',
            self::Cancelled => 'Geannuleerd',
        };
    }

    public function isOpen(): bool
    {
        return ! in_array($this, [self::Completed, self::Cancelled], true);
    }

    /** @return list<string> */
    public static function openValues(): array
    {
        return [self::New->value, self::Scheduled->value, self::InProgress->value];
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $status) => ['value' => $status->value, 'label' => $status->label()], self::cases());
    }
}
