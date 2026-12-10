<?php

namespace App\Models;

use App\Domain\Billing\Enums\BillingInterval;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A payment at the provider, as last fetched from it. No card or bank details are stored.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $subscription_id
 * @property string $plan_id
 * @property BillingInterval $interval
 * @property string $provider
 * @property string|null $provider_payment_id
 * @property string $sequence_type
 * @property int $amount_cents
 * @property string $currency
 * @property string $status
 * @property Carbon|null $paid_at
 * @property string|null $created_by_user_id
 * @property Carbon $created_at
 * @property-read Plan $plan
 * @property-read Subscription $subscription
 */
class Payment extends Model
{
    use HasUuids;

    public const FIRST = 'first';

    public const RECURRING = 'recurring';

    /** Final statuses at Mollie; anything else may still change. */
    public const FINAL_STATUSES = ['paid', 'failed', 'expired', 'canceled'];

    /** @var list<string> */
    protected $guarded = ['*'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'interval' => BillingInterval::class,
            'amount_cents' => 'integer',
            'paid_at' => 'datetime',
        ];
    }

    public function isOpen(): bool
    {
        return ! in_array($this->status, self::FINAL_STATUSES, true);
    }

    /** @return BelongsTo<Plan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    /** @return BelongsTo<Subscription, $this> */
    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }
}
