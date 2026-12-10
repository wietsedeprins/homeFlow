<?php

namespace App\Models;

use App\Domain\Billing\Enums\BillingInterval;
use App\Domain\Billing\Enums\PlanLimit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A Pro plan with its prices and limits (BILL-001, BILL-002). Configured in the database.
 *
 * @property string $id
 * @property string $key
 * @property string $name
 * @property string|null $description
 * @property int|null $monthly_price_cents
 * @property int|null $yearly_price_cents
 * @property string $currency
 * @property bool $is_active
 * @property int $sort_order
 * @property Carbon $created_at
 * @property-read Collection<int, PlanFeature> $features
 */
class Plan extends Model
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
            'monthly_price_cents' => 'integer',
            'yearly_price_cents' => 'integer',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function priceCents(BillingInterval $interval): ?int
    {
        return match ($interval) {
            BillingInterval::Month => $this->monthly_price_cents,
            BillingInterval::Year => $this->yearly_price_cents,
        };
    }

    /** The limit for the key, or null when the plan sets none. */
    public function limit(PlanLimit $limit): ?int
    {
        $feature = $this->features->firstWhere('key', $limit->value);
        $value = $feature?->limit_value;

        return $value === null ? null : (int) $value;
    }

    /** @param  Builder<self>  $query */
    public function scopeAvailable(Builder $query): void
    {
        $query->where('is_active', true)->orderBy('sort_order');
    }

    /** @return HasMany<PlanFeature, $this> */
    public function features(): HasMany
    {
        return $this->hasMany(PlanFeature::class);
    }
}
