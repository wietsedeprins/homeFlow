<?php

namespace App\Domain\Billing\Actions;

use App\Domain\Billing\Enums\SubscriptionStatus;
use App\Domain\Billing\Gateways\PaymentGateway;
use App\Domain\Billing\Gateways\ProviderPayment;
use App\Models\Payment;
use App\Models\Subscription;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Apply a provider payment to the local subscription (BILL-003, ADR 0014). Called by the webhook
 * and by the return page with only a payment id: the status is always fetched from the provider.
 * Idempotent: billing_events stores (provider, payment, status) once, so a repeated webhook or a
 * retry after a crash never extends a period twice.
 */
class ProcessPayment
{
    public const PROCESSED = 'processed';

    public const DUPLICATE = 'duplicate';

    public const IGNORED = 'ignored';

    public function __construct(
        private readonly PaymentGateway $gateway,
        private readonly AuditLogger $audit,
    ) {}

    public function handle(string $providerPaymentId): string
    {
        $remote = $this->gateway->getPayment($providerPaymentId);

        if ($remote === null) {
            return self::IGNORED;
        }

        return DB::transaction(function () use ($remote) {
            $payment = Payment::query()
                ->where('provider', $this->gateway->name())
                ->where('provider_payment_id', $remote->id)
                ->lockForUpdate()
                ->first();

            $subscription = $payment !== null
                ? Subscription::query()->whereKey($payment->subscription_id)->lockForUpdate()->first()
                : $this->subscriptionOfRenewal($remote);

            // Only payments of our own customer for this subscription count.
            if ($subscription === null || $remote->customerId === null || $remote->customerId !== $subscription->provider_customer_id) {
                return self::IGNORED;
            }

            $inserted = DB::table('billing_events')->insertOrIgnore([
                'id' => (string) Str::uuid7(),
                'provider' => $this->gateway->name(),
                'resource_id' => $remote->id,
                'resource_status' => $remote->status,
                'organization_id' => $subscription->organization_id,
                'result' => self::PROCESSED,
                'created_at' => now(),
            ]);

            if ($inserted === 0) {
                return self::DUPLICATE;
            }

            $payment ??= $this->newRenewalPayment($subscription, $remote);
            $payment->status = $remote->status;
            $payment->amount_cents = $remote->amountCents;
            $payment->paid_at = $remote->status === 'paid' ? ($remote->paidAt ?? now()) : null;
            $payment->save();

            match (true) {
                $remote->status === 'paid' && $payment->sequence_type === Payment::FIRST => $this->activate($subscription, $payment, $remote),
                $remote->status === 'paid' => $this->renew($subscription, $payment),
                $payment->sequence_type === Payment::RECURRING && in_array($remote->status, ['failed', 'expired', 'canceled'], true) => $this->pastDue($subscription, $payment),
                default => null,
            };

            return self::PROCESSED;
        });
    }

    private function subscriptionOfRenewal(ProviderPayment $remote): ?Subscription
    {
        if ($remote->subscriptionId === null) {
            return null;
        }

        return Subscription::query()
            ->where('provider', $this->gateway->name())
            ->where('provider_subscription_id', $remote->subscriptionId)
            ->lockForUpdate()
            ->first();
    }

    private function newRenewalPayment(Subscription $subscription, ProviderPayment $remote): Payment
    {
        $payment = new Payment;
        $payment->organization_id = $subscription->organization_id;
        $payment->subscription_id = $subscription->id;
        $payment->plan_id = $subscription->plan_id;
        $payment->interval = $subscription->interval ?? throw new \RuntimeException('Renewal without interval.');
        $payment->provider = $this->gateway->name();
        $payment->provider_payment_id = $remote->id;
        $payment->sequence_type = Payment::RECURRING;
        $payment->currency = $remote->currency;

        return $payment;
    }

    /** First payment paid: the mandate exists, so the provider subscription can start. */
    private function activate(Subscription $subscription, Payment $payment, ProviderPayment $remote): void
    {
        $paidAt = $payment->paid_at ?? now();
        $periodEnd = $payment->interval->addTo($paidAt);
        $plan = $payment->plan;

        // A second paid checkout replaces the running provider subscription.
        if ($subscription->isRenewing()) {
            $this->gateway->cancelSubscription((string) $subscription->provider_customer_id, (string) $subscription->provider_subscription_id);
        }

        $subscription->provider_subscription_id = $this->gateway->createSubscription(
            customerId: (string) $subscription->provider_customer_id,
            amountCents: $payment->amount_cents,
            currency: $payment->currency,
            interval: $payment->interval,
            description: ManageSubscription::description($plan, $payment->interval),
            startDate: $periodEnd,
            webhookUrl: route('billing.webhooks.mollie'),
            metadata: ['organization_id' => $subscription->organization_id],
        );
        $subscription->provider_mandate_id = $remote->mandateId;
        $subscription->status = SubscriptionStatus::Active;
        $subscription->plan_id = $plan->id;
        $subscription->interval = $payment->interval;
        $subscription->current_period_ends_at = $periodEnd;
        $subscription->grace_ends_at = null;
        $subscription->cancelled_at = null;
        $subscription->save();

        $this->record(AuditEvent::BILLING_SUBSCRIPTION_ACTIVATED, $subscription, $payment);
    }

    /** A renewal paid: the next period follows on the previous one. */
    private function renew(Subscription $subscription, Payment $payment): void
    {
        $from = $subscription->current_period_ends_at ?? $payment->paid_at ?? now();
        $subscription->current_period_ends_at = $payment->interval->addTo($from);

        if ($subscription->status === SubscriptionStatus::PastDue) {
            $subscription->status = SubscriptionStatus::Active;
        }

        $subscription->grace_ends_at = null;
        $subscription->save();

        $this->record(AuditEvent::BILLING_SUBSCRIPTION_RENEWED, $subscription, $payment);
    }

    /** A renewal failed: the grace period starts once (BILL-005). */
    private function pastDue(Subscription $subscription, Payment $payment): void
    {
        if (in_array($subscription->status, [SubscriptionStatus::Active, SubscriptionStatus::PastDue], true)) {
            $subscription->status = SubscriptionStatus::PastDue;
            $subscription->grace_ends_at ??= now()->addDays(config()->integer('homeflow.billing.grace_days'));
            $subscription->save();
        }

        $this->record(AuditEvent::BILLING_PAYMENT_FAILED, $subscription, $payment);
    }

    private function record(string $event, Subscription $subscription, Payment $payment): void
    {
        $this->audit->record($event, null, $subscription->organization, $payment, [
            'plan' => $payment->plan->key,
            'amount_cents' => $payment->amount_cents,
            'status' => $payment->status,
        ]);
    }
}
