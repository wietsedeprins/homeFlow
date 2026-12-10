<?php

namespace App\Domain\Assets\Enums;

/** Archiving is separate (archived_at), so a restored installation keeps its status. */
enum AssetStatus: string
{
    case InUse = 'in_use';
    case OutOfService = 'out_of_service';

    public function label(): string
    {
        return match ($this) {
            self::InUse => 'In gebruik',
            self::OutOfService => 'Buiten gebruik',
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $status) => ['value' => $status->value, 'label' => $status->label()], self::cases());
    }
}
