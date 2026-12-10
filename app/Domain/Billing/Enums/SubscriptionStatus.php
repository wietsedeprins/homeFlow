<?php

namespace App\Domain\Billing\Enums;

/** Stored status of a subscription. What a member may do follows from BillingState. */
enum SubscriptionStatus: string
{
    case Trialing = 'trialing';
    case Active = 'active';
    case PastDue = 'past_due';
    case Cancelled = 'cancelled';
}
