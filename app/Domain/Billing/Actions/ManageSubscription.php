<?php

namespace App\Domain\Billing\Actions;

use App\Domain\Billing\Entitlements;
use App\Domain\Billing\Enums\BillingInterval;
use App\Domain\Billing\Enums\BillingState;
use App\Domain\Billing\Enums\PlanLimit;
use App\Domain\Billing\Enums\SubscriptionStatus;
use App\Domain\Billing\Gateways\PaymentGateway;
use App\Domain\Organizations\Enums\OrganizationPermission;
use App\Models\OrganizationMember;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Subscription;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Checkout, plan change and cancellation by an owner or admin (ADR 0014). None of these sets a
 * subscription to paid: only a payment fetched from the provider does (ProcessPayment).
 */
class ManageSubscription
{
    public function __construct(
        private readonly PaymentGateway $gateway,
        private readonly Entitlements $entitlements,
        private readonly AuditLogger $audit,
    ) {}

    /** Start the first payment for a plan. Returns the provider's checkout URL. */
    public function checkout(OrganizationMember $actor, Plan $plan, BillingInterval $interval): string
    {
        $this->authorize($actor);
        $organization = $actor->organization;
        $amount = $plan->priceCents($interval);

        if (! $plan->is_active || $amount === null || $amount <= 0) {
            throw ValidationException::withMessages(['plan' => 'Dit abonnement is niet beschikbaar.']);
        }

        $this->ensureFits($actor, $plan);

        return DB::transaction(function () use ($actor, $organization, $plan, $interval, $amount) {
            $subscription = $this->lock($this->entitlements->subscription($organization));

            // During grace or read-only a new checkout is how to pay again: it replaces the mandate.
            if ($subscription->isRenewing() && $subscription->state() === BillingState::Active) {
                throw ValidationException::withMessages(['plan' => 'Je hebt al een lopend abonnement. Wijzig het plan in plaats van opnieuw af te rekenen.']);
            }

            if ($subscription->provider_customer_id === null || $subscription->provider !== $this->gateway->name()) {
                $subscription->provider = $this->gateway->name();
                $subscription->provider_customer_id = $this->gateway->createCustomer($organization->name, $organization->id);
                $subscription->save();
            }

            $paymentId = (string) Str::uuid7();
            $providerPayment = $this->gateway->createFirstPayment(
                customerId: $subscription->provider_customer_id,
                amountCents: $amount,
                currency: $plan->currency,
                description: self::description($plan, $interval),
                redirectUrl: route('organization.billing.return', $paymentId),
                webhookUrl: route('billing.webhooks.mollie'),
                metadata: ['organization_id' => $organization->id, 'payment_id' => $paymentId],
            );

            $payment = new Payment;
            $payment->id = $paymentId;
            $payment->organization_id = $organization->id;
            $payment->subscription_id = $subscription->id;
            $payment->plan_id = $plan->id;
            $payment->interval = $interval;
            $payment->provider = $this->gateway->name();
            $payment->provider_payment_id = $providerPayment->id;
            $payment->sequence_type = Payment::FIRST;
            $payment->amount_cents = $amount;
            $payment->currency = $plan->currency;
            $payment->status = 'open';
            $payment->created_by_user_id = $actor->user_id;
            $payment->save();

            $this->audit->record(AuditEvent::BILLING_CHECKOUT_STARTED, $actor->user, $organization, $payment, [
                'plan' => $plan->key,
                'interval' => $interval->value,
                'amount_cents' => $amount,
            ]);

            if ($providerPayment->checkoutUrl === null) {
                throw ValidationException::withMessages(['plan' => 'De betaalpagina is niet beschikbaar. Probeer het later opnieuw.']);
            }

            return $providerPayment->checkoutUrl;
        });
    }

    /**
     * Switch a running subscription to another plan. Limits change at once; the new price is
     * charged from the next renewal (no proration).
     */
    public function changePlan(OrganizationMember $actor, Plan $plan): void
    {
        $this->authorize($actor);
        $organization = $actor->organization;

        DB::transaction(function () use ($actor, $organization, $plan) {
            $subscription = $this->lock($this->entitlements->subscription($organization));
            $interval = $subscription->interval;

            if (! $subscription->isRenewing() || $subscription->state() !== BillingState::Active || $interval === null) {
                throw ValidationException::withMessages(['plan' => 'Je kan alleen het plan van een actief, lopend abonnement wijzigen.']);
            }

            $amount = $plan->priceCents($interval);

            if (! $plan->is_active || $amount === null || $plan->id === $subscription->plan_id) {
                throw ValidationException::withMessages(['plan' => 'Kies een ander, beschikbaar abonnement.']);
            }

            $this->ensureFits($actor, $plan);

            $this->gateway->updateSubscription(
                (string) $subscription->provider_customer_id,
                (string) $subscription->provider_subscription_id,
                $amount,
                $plan->currency,
                self::description($plan, $interval),
            );

            $from = $subscription->plan->key;
            $subscription->plan_id = $plan->id;
            $subscription->save();

            $this->audit->record(AuditEvent::BILLING_PLAN_CHANGED, $actor->user, $organization, $subscription, [
                'from' => $from,
                'to' => $plan->key,
            ]);
        });
    }

    /** Stop renewing. The organization keeps working until the end of the paid period. */
    public function cancel(OrganizationMember $actor): void
    {
        $this->authorize($actor);
        $organization = $actor->organization;

        DB::transaction(function () use ($actor, $organization) {
            $subscription = $this->lock($this->entitlements->subscription($organization));

            if (! $subscription->isRenewing()) {
                throw ValidationException::withMessages(['plan' => 'Er is geen lopend abonnement om op te zeggen.']);
            }

            $this->gateway->cancelSubscription((string) $subscription->provider_customer_id, (string) $subscription->provider_subscription_id);

            $subscription->status = SubscriptionStatus::Cancelled;
            $subscription->cancelled_at = now();
            $subscription->save();

            $this->audit->record(AuditEvent::BILLING_SUBSCRIPTION_CANCELLED, $actor->user, $organization, $subscription, [
                'plan' => $subscription->plan->key,
                'ends_at' => $subscription->current_period_ends_at?->toIso8601String(),
            ]);
        });
    }

    public static function description(Plan $plan, BillingInterval $interval): string
    {
        return "HomeFlow {$plan->name} ({$interval->label()})";
    }

    private function authorize(OrganizationMember $actor): void
    {
        if (! $actor->isActive() || ! $actor->role->can(OrganizationPermission::ManageBilling)) {
            throw new AuthorizationException('Alleen een eigenaar of beheerder beheert het abonnement.');
        }
    }

    /** A smaller plan is refused while the current usage does not fit in it. */
    private function ensureFits(OrganizationMember $actor, Plan $plan): void
    {
        $exceeded = $this->entitlements->exceededOn($actor->organization, $plan);

        if ($exceeded !== []) {
            $labels = implode(', ', array_map(fn (PlanLimit $limit) => Str::lower($limit->label()), $exceeded));

            throw ValidationException::withMessages(['plan' => "Je huidige gebruik past niet in {$plan->name} ({$labels}). Verminder het eerst."]);
        }
    }

    private function lock(Subscription $subscription): Subscription
    {
        return Subscription::query()->whereKey($subscription->id)->lockForUpdate()->firstOrFail();
    }
}
