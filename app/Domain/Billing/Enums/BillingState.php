<?php

namespace App\Domain\Billing\Enums;

/**
 * What a subscription allows right now, derived from its status and dates (ADR 0014). Only
 * ReadOnly blocks changes; viewing, billing and export always keep working.
 */
enum BillingState: string
{
    case Trial = 'trial';
    case Active = 'active';
    /** A payment failed or is late: normal use until the grace period ends. */
    case Grace = 'grace';
    /** Cancelled: normal use until the end of the paid period. */
    case Cancelling = 'cancelling';
    case ReadOnly = 'read_only';

    public function label(): string
    {
        return match ($this) {
            self::Trial => 'Proefperiode',
            self::Active => 'Actief',
            self::Grace => 'Betaling mislukt',
            self::Cancelling => 'Opgezegd',
            self::ReadOnly => 'Alleen-lezen',
        };
    }

    public function allowsChanges(): bool
    {
        return $this !== self::ReadOnly;
    }
}
