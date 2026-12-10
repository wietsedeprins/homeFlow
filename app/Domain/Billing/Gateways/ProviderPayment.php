<?php

namespace App\Domain\Billing\Gateways;

use Illuminate\Support\Carbon;

/** A payment as the provider reports it. Only this, fetched by id, decides a payment status. */
final readonly class ProviderPayment
{
    /**
     * @param  array<string, string>  $metadata
     */
    public function __construct(
        public string $id,
        public string $status,
        public string $sequenceType,
        public int $amountCents,
        public string $currency,
        public ?string $customerId,
        public ?string $subscriptionId,
        public ?string $mandateId,
        public ?Carbon $paidAt,
        public array $metadata = [],
        public ?string $checkoutUrl = null,
    ) {}
}
