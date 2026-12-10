<?php

namespace App\Domain\Billing\Gateways;

use App\Domain\Billing\Enums\BillingInterval;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

/**
 * Mollie API v2 over HTTPS with the API key (ADR 0014). Mollie webhooks carry only an id, so
 * every status is read back from the API with our key; a forged webhook cannot change anything.
 */
class MollieGateway implements PaymentGateway
{
    public function __construct(private readonly string $apiKey, private readonly string $baseUrl) {}

    public function name(): string
    {
        return 'mollie';
    }

    public function createCustomer(string $name, string $organizationId): string
    {
        $data = $this->send('post', 'customers', ['name' => $name, 'metadata' => ['organization_id' => $organizationId]]);

        return $this->string($data, 'id');
    }

    public function createFirstPayment(string $customerId, int $amountCents, string $currency, string $description, string $redirectUrl, string $webhookUrl, array $metadata): ProviderPayment
    {
        $data = $this->send('post', 'payments', [
            'amount' => self::amount($amountCents, $currency),
            'customerId' => $customerId,
            'sequenceType' => 'first',
            'description' => $description,
            'redirectUrl' => $redirectUrl,
            'webhookUrl' => $webhookUrl,
            'metadata' => $metadata,
        ]);

        return $this->payment($data);
    }

    public function getPayment(string $paymentId): ?ProviderPayment
    {
        $response = $this->request()->get('payments/'.rawurlencode($paymentId));

        if ($response->status() === 404) {
            return null;
        }

        return $this->payment($this->json($response));
    }

    public function createSubscription(string $customerId, int $amountCents, string $currency, BillingInterval $interval, string $description, Carbon $startDate, string $webhookUrl, array $metadata): string
    {
        $data = $this->send('post', 'customers/'.rawurlencode($customerId).'/subscriptions', [
            'amount' => self::amount($amountCents, $currency),
            'interval' => $interval->providerInterval(),
            'startDate' => $startDate->toDateString(),
            'description' => $description,
            'webhookUrl' => $webhookUrl,
            'metadata' => $metadata,
        ]);

        return $this->string($data, 'id');
    }

    public function updateSubscription(string $customerId, string $subscriptionId, int $amountCents, string $currency, string $description): void
    {
        $this->send('patch', 'customers/'.rawurlencode($customerId).'/subscriptions/'.rawurlencode($subscriptionId), [
            'amount' => self::amount($amountCents, $currency),
            'description' => $description,
        ]);
    }

    public function cancelSubscription(string $customerId, string $subscriptionId): void
    {
        $response = $this->request()->delete('customers/'.rawurlencode($customerId).'/subscriptions/'.rawurlencode($subscriptionId));

        // Already cancelled at Mollie is fine.
        if (! $response->successful() && ! in_array($response->status(), [404, 422], true)) {
            throw new BillingProviderException("Mollie weigerde het opzeggen (HTTP {$response->status()}).");
        }
    }

    /** @return array{currency: string, value: string} */
    public static function amount(int $cents, string $currency): array
    {
        return ['currency' => $currency, 'value' => number_format($cents / 100, 2, '.', '')];
    }

    private function request(): PendingRequest
    {
        if ($this->apiKey === '') {
            throw new BillingProviderException('MOLLIE_KEY ontbreekt.');
        }

        return Http::baseUrl(rtrim($this->baseUrl, '/').'/')
            ->withToken($this->apiKey)
            ->acceptJson()
            ->timeout(15)
            ->retry(2, 200, throw: false);
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    private function send(string $method, string $path, array $body): array
    {
        try {
            $response = match ($method) {
                'post' => $this->request()->post($path, $body),
                'patch' => $this->request()->patch($path, $body),
                default => throw new BillingProviderException('Onbekende methode.'),
            };
        } catch (ConnectionException) {
            throw new BillingProviderException('Mollie is niet bereikbaar.');
        }

        return $this->json($response);
    }

    /** @return array<string, mixed> */
    private function json(Response $response): array
    {
        if (! $response->successful()) {
            throw new BillingProviderException("Mollie gaf een fout (HTTP {$response->status()}).");
        }

        $data = $response->json();

        if (! is_array($data)) {
            throw new BillingProviderException('Mollie gaf een onverwacht antwoord.');
        }

        $result = [];

        foreach ($data as $key => $value) {
            if (is_string($key)) {
                $result[$key] = $value;
            }
        }

        return $result;
    }

    /** @param  array<string, mixed>  $data */
    private function payment(array $data): ProviderPayment
    {
        $amount = is_array($data['amount'] ?? null) ? $data['amount'] : [];
        $value = is_string($amount['value'] ?? null) ? $amount['value'] : '0';
        $links = is_array($data['_links'] ?? null) ? $data['_links'] : [];
        $checkout = is_array($links['checkout'] ?? null) ? $links['checkout'] : [];
        $metadata = [];

        foreach (is_array($data['metadata'] ?? null) ? $data['metadata'] : [] as $key => $item) {
            if (is_string($key) && is_scalar($item)) {
                $metadata[$key] = (string) $item;
            }
        }

        return new ProviderPayment(
            id: $this->string($data, 'id'),
            status: $this->string($data, 'status'),
            sequenceType: $this->optional($data, 'sequenceType') ?? 'oneoff',
            amountCents: (int) round(((float) $value) * 100),
            currency: is_string($amount['currency'] ?? null) ? $amount['currency'] : 'EUR',
            customerId: $this->optional($data, 'customerId'),
            subscriptionId: $this->optional($data, 'subscriptionId'),
            mandateId: $this->optional($data, 'mandateId'),
            paidAt: ($paidAt = $this->optional($data, 'paidAt')) === null ? null : Carbon::parse($paidAt),
            metadata: $metadata,
            checkoutUrl: is_string($checkout['href'] ?? null) ? $checkout['href'] : null,
        );
    }

    /** @param  array<string, mixed>  $data */
    private function string(array $data, string $key): string
    {
        $value = $data[$key] ?? null;

        if (! is_string($value) || $value === '') {
            throw new BillingProviderException("Mollie gaf geen {$key} terug.");
        }

        return $value;
    }

    /** @param  array<string, mixed>  $data */
    private function optional(array $data, string $key): ?string
    {
        $value = $data[$key] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }
}
