<?php

namespace App\Domain\Assets\Enums;

enum FieldType: string
{
    case Text = 'text';
    case Integer = 'integer';
    case Decimal = 'decimal';
    case Select = 'select';
    case Boolean = 'boolean';
    case Date = 'date';
}
