<?php

namespace App\Models;

use App\Domain\Maintenance\Enums\IntervalUnit;
use App\Domain\Maintenance\Enums\MaintenanceTaskStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * A recurring (or one-off) maintenance plan of a property, optionally for one installation
 * (ADR 0011). The frequency is always chosen by the user; HomeFlow never fills in legal
 * frequencies. Links, schedule state and creator are set by the actions.
 *
 * @property string $id
 * @property string $property_id
 * @property string|null $asset_id
 * @property string $title
 * @property string|null $description
 * @property int|null $interval_value
 * @property IntervalUnit|null $interval_unit
 * @property Carbon|null $next_due_on
 * @property bool $is_active
 * @property string|null $created_by_user_id
 * @property string|null $created_by_organization_id
 * @property Carbon $created_at
 * @property Carbon|null $stopped_at
 * @property-read Property $property
 * @property-read Asset|null $asset
 * @property-read MaintenanceTask|null $openTask
 */
#[Fillable(['title', 'description', 'interval_value', 'interval_unit'])]
class MaintenancePlan extends Model
{
    use HasUuids;

    /** @var array<string, mixed> */
    protected $attributes = [
        'is_active' => true,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'interval_value' => 'integer',
            'interval_unit' => IntervalUnit::class,
            'next_due_on' => 'date',
            'is_active' => 'boolean',
            'stopped_at' => 'datetime',
        ];
    }

    public function isRecurring(): bool
    {
        return $this->interval_unit !== null && $this->interval_value !== null;
    }

    /** The next date after the given one, or null for a one-off plan. */
    public function nextAfter(Carbon $date): ?Carbon
    {
        if ($this->interval_unit === null || $this->interval_value === null) {
            return null;
        }

        return Carbon::instance($this->interval_unit->add($date, $this->interval_value))->startOfDay();
    }

    public function frequencyLabel(): string
    {
        return $this->interval_unit === null || $this->interval_value === null
            ? 'Eenmalig'
            : ucfirst($this->interval_unit->label($this->interval_value));
    }

    /** @param  Builder<self>  $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /** @return BelongsTo<Property, $this> */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /** @return BelongsTo<Asset, $this> */
    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    /** @return HasMany<MaintenanceTask, $this> */
    public function tasks(): HasMany
    {
        return $this->hasMany(MaintenanceTask::class);
    }

    /** @return HasOne<MaintenanceTask, $this> */
    public function openTask(): HasOne
    {
        return $this->hasOne(MaintenanceTask::class)->where('status', MaintenanceTaskStatus::Planned->value);
    }
}
