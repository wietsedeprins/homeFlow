<?php

namespace App\Domain\Properties\Enums;

enum MembershipStatus: string
{
    case Active = 'active';
    case Removed = 'removed';
}
