<?php

namespace App\Domain\Organizations\Enums;

enum MembershipStatus: string
{
    case Active = 'active';
    case Removed = 'removed';
}
