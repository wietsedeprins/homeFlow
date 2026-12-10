<?php

namespace App\Models;

use App\Domain\Billing\Enums\BillingInterval;
use App\Domain\Billing\Enums\BillingState;
use App\Domain\Billing\Enums\SubscriptionStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Local projection of an organization's subscription (ADR 0014). The payment provider's
 * webhooks decide the status; nothing is mass assignable.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $plan_id
 * @property SubscriptionStatus $status
 * @property BillingInterval|null $interval
 * @property Carbon|null $trial_ends_at
 * @property Carbon|null $current_period_ends_at
 * @property Carbon|null $grace_ends_at
 * @property Carbon|null $cancelled_at
 * @property string|null $provider
 * @property string|null $provider_customer_id
 * @property string|null $provider_subscription_id
 * @property string|null $provider_mandate_id
 * @property Carbon $created_at
 * @property-read Organization $organization
 * @property-read Plan $plan
 */
class Subscription extends Model
{
    use HasUuids;

    /** @var list<string> */
    protected $guarded = ['*'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => SubscriptionStatus::class,
            'interval' => BillingInterval::class,
            'trial_ends_at' => 'datetime',
            'current_period_ends_at' => 'datetime',
            'grace_ends_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    /** What the subscription allows right now. Dates decide; no scheduler is needed. */
    public function state(): BillingState
    {
        $now = now();

        return match ($this->status) {
            SubscriptionStatus::Trialing => $this->trial_ends_at?->isAfter($now) ? BillingState::Trial : BillingState::ReadOnly,
            SubscriptionStatus::PastDue => $this->grace_ends_at?->isAfter($now) ? BillingState::Grace : BillingState::ReadOnly,
            SubscriptionStatus::Cancelled => $this->current_period_ends_at?->isAfter($now) ? BillingState::Cancelling : BillingState::ReadOnly,
            SubscriptionStatus::Active => match (true) {
                $this->current_period_ends_at === null => BillingState::ReadOnly,
                $this->current_period_ends_at->isAfter($now) => BillingState::Active,
                // The renewal has not been confirmed yet: same grace as for a failed payment.
                $this->latePaymentGraceEndsAt()?->isAfter($now) ?? false => BillingState::Grace,
                default => BillingState::ReadOnly,
            },
        };
    }

    /** End of the period in which the organization may still make changes. */
    public function usableUntil(): ?Carbon
    {
        return match ($this->status) {
            SubscriptionStatus::Trialing => $this->trial_ends_at,
            SubscriptionStatus::PastDue => $this->grace_ends_at,
            SubscriptionStatus::Cancelled => $this->current_period_ends_at,
            SubscriptionStatus::Active => $this->current_period_ends_at?->isFuture() ? $this->current_period_ends_at : $this->latePaymentGraceEndsAt(),
        };
    }

    /** Whether a provider subscription keeps renewing (paid and not cancelled). */
    public function isRenewing(): bool
    {
        return in_array($this->status, [SubscriptionStatus::Active, SubscriptionStatus::PastDue], true)
            && $this->provider_subscription_id !== null;
    }

    private function latePaymentGraceEndsAt(): ?Carbon
    {
        return $this->current_period_ends_at?->copy()->addDays(config()->integer('homeflow.billing.grace_days'));
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return BelongsTo<Plan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    /** @return HasMany<Payment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }
}
