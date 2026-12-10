<?php

namespace App\Domain\Access\Enums;

enum GrantStatus: string
{
    case Pending = 'pending';
    case InvitationExpired = 'invitation_expired';
    case Active = 'active';
    case Expired = 'expired';
    case Revoked = 'revoked';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Wacht op aanvaarding',
            self::InvitationExpired => 'Uitnodiging verlopen',
            self::Active => 'Actief',
            self::Expired => 'Verlopen',
            self::Revoked => 'Ingetrokken',
        };
    }
}
