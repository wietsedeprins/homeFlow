<?php

namespace App\Domain\Properties\Enums;

enum PropertyStatus: string
{
    case Active = 'active';
    case Archived = 'archived';
}
