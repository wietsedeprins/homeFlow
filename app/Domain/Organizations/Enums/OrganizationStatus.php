<?php

namespace App\Domain\Organizations\Enums;

enum OrganizationStatus: string
{
    case Active = 'active';
    case Archived = 'archived';
}
