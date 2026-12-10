<?php

namespace App\Domain\Billing\Gateways;

use App\Domain\Billing\Enums\BillingInterval;
use Illuminate\Support\Carbon;

/**
 * The payment provider (ADR 0014). Mollie in production; FakeGateway locally and in tests.
 * Amounts are in cents. Errors from the provider throw BillingProviderException.
 */
interface PaymentGateway
{
    public function name(): string;

    public function createCustomer(string $name, string $organizationId): string;

    /**
     * The first payment of a subscription: it creates the mandate for later renewals.
     *
     * @param  array<string, string>  $metadata
     */
    public function createFirstPayment(
        string $customerId,
        int $amountCents,
        string $currency,
        string $description,
        string $redirectUrl,
        string $webhookUrl,
        array $metadata,
    ): ProviderPayment;

    public function getPayment(string $paymentId): ?ProviderPayment;

    /**
     * @param  array<string, string>  $metadata
     */
    public function createSubscription(
        string $customerId,
        int $amountCents,
        string $currency,
        BillingInterval $interval,
        string $description,
        Carbon $startDate,
        string $webhookUrl,
        array $metadata,
    ): string;

    public function updateSubscription(string $customerId, string $subscriptionId, int $amountCents, string $currency, string $description): void;

    public function cancelSubscription(string $customerId, string $subscriptionId): void;
}
