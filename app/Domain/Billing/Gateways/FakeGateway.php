<?php

namespace App\Domain\Billing\Gateways;

use App\Domain\Billing\Enums\BillingInterval;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Stand-in for Mollie in development and tests (driver "fake"). Payments live in the cache; the
 * local checkout page decides their status. Refused in production (BillingServiceProvider).
 */
class FakeGateway implements PaymentGateway
{
    private const PREFIX = 'billing-fake:';

    public function __construct(private readonly Repository $cache) {}

    public function name(): string
    {
        return 'fake';
    }

    public function createCustomer(string $name, string $organizationId): string
    {
        return 'cst_fake_'.Str::random(10);
    }

    public function createFirstPayment(string $customerId, int $amountCents, string $currency, string $description, string $redirectUrl, string $webhookUrl, array $metadata): ProviderPayment
    {
        $id = 'tr_fake_'.Str::random(12);
        $this->store([
            'id' => $id,
            'status' => 'open',
            'sequenceType' => 'first',
            'amountCents' => $amountCents,
            'currency' => $currency,
            'customerId' => $customerId,
            'subscriptionId' => null,
            'mandateId' => null,
            'paidAt' => null,
            'metadata' => $metadata,
            'redirectUrl' => $redirectUrl,
        ]);

        return $this->getPayment($id) ?? throw new BillingProviderException('Betaling niet bewaard.');
    }

    public function getPayment(string $paymentId): ?ProviderPayment
    {
        $data = $this->load($paymentId);

        if ($data === null) {
            return null;
        }

        return new ProviderPayment(
            id: $data['id'],
            status: $data['status'],
            sequenceType: $data['sequenceType'],
            amountCents: $data['amountCents'],
            currency: $data['currency'],
            customerId: $data['customerId'],
            subscriptionId: $data['subscriptionId'],
            mandateId: $data['mandateId'],
            paidAt: $data['paidAt'] === null ? null : Carbon::parse($data['paidAt']),
            metadata: $data['metadata'],
            checkoutUrl: $data['status'] === 'open' ? route('billing.fake-checkout.show', $data['id']) : null,
        );
    }

    public function createSubscription(string $customerId, int $amountCents, string $currency, BillingInterval $interval, string $description, Carbon $startDate, string $webhookUrl, array $metadata): string
    {
        return 'sub_fake_'.Str::random(10);
    }

    public function updateSubscription(string $customerId, string $subscriptionId, int $amountCents, string $currency, string $description): void {}

    public function cancelSubscription(string $customerId, string $subscriptionId): void {}

    /** The local checkout page: pay, or let the payment fail. */
    public function settle(string $paymentId, string $status): ?string
    {
        $data = $this->load($paymentId);

        if ($data === null || $data['status'] !== 'open' || ! in_array($status, ['paid', 'failed', 'canceled'], true)) {
            return null;
        }

        $data['status'] = $status;
        $data['paidAt'] = $status === 'paid' ? now()->toIso8601String() : null;
        $data['mandateId'] = $status === 'paid' ? 'mdt_fake_'.Str::random(10) : null;
        $this->store($data);

        return $data['redirectUrl'];
    }

    /** A renewal charged by the provider subscription (for billing:fake-renewal and tests). */
    public function renewal(string $customerId, string $subscriptionId, int $amountCents, string $currency, bool $paid): string
    {
        $id = 'tr_fake_'.Str::random(12);
        $this->store([
            'id' => $id,
            'status' => $paid ? 'paid' : 'failed',
            'sequenceType' => 'recurring',
            'amountCents' => $amountCents,
            'currency' => $currency,
            'customerId' => $customerId,
            'subscriptionId' => $subscriptionId,
            'mandateId' => null,
            'paidAt' => $paid ? now()->toIso8601String() : null,
            'metadata' => [],
            'redirectUrl' => '',
        ]);

        return $id;
    }

    /**
     * @param  array{id: string, status: string, sequenceType: string, amountCents: int, currency: string, customerId: string|null, subscriptionId: string|null, mandateId: string|null, paidAt: string|null, metadata: array<string, string>, redirectUrl: string}  $data
     */
    private function store(array $data): void
    {
        $this->cache->put(self::PREFIX.$data['id'], $data, now()->addDay());
    }

    /**
     * @return array{id: string, status: string, sequenceType: string, amountCents: int, currency: string, customerId: string|null, subscriptionId: string|null, mandateId: string|null, paidAt: string|null, metadata: array<string, string>, redirectUrl: string}|null
     */
    private function load(string $paymentId): ?array
    {
        $data = $this->cache->get(self::PREFIX.$paymentId);

        return self::valid($data) ? $data : null;
    }

    /**
     * @phpstan-assert-if-true array{id: string, status: string, sequenceType: string, amountCents: int, currency: string, customerId: string|null, subscriptionId: string|null, mandateId: string|null, paidAt: string|null, metadata: array<string, string>, redirectUrl: string} $data
     */
    private static function valid(mixed $data): bool
    {
        return is_array($data) && isset($data['id'], $data['status'], $data['sequenceType'], $data['currency'])
            && is_string($data['id']) && is_int($data['amountCents'] ?? null);
    }
}
