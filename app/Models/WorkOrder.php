<?php

namespace App\Models;

use App\Domain\WorkOrders\Enums\WorkOrderPriority;
use App\Domain\WorkOrders\Enums\WorkOrderStatus;
use Database\Factories\WorkOrderFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A service request or intervention of an organization at a property (ADR 0012). It never gives
 * access to the property by itself. Organization, number, status, assignee and timestamps are set
 * by the actions only.
 *
 * @property string $id
 * @property string $organization_id
 * @property int $number
 * @property string $property_id
 * @property string|null $asset_id
 * @property string $title
 * @property string|null $description
 * @property WorkOrderStatus $status
 * @property WorkOrderPriority $priority
 * @property Carbon|null $scheduled_on
 * @property string|null $assigned_to_user_id
 * @property string|null $created_by_user_id
 * @property Carbon|null $started_at
 * @property Carbon|null $completed_at
 * @property string|null $completed_by_user_id
 * @property string|null $report
 * @property Carbon|null $cancelled_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Organization $organization
 * @property-read Property $property
 * @property-read Asset|null $asset
 * @property-read User|null $assignee
 */
#[Fillable(['title', 'description', 'priority', 'scheduled_on'])]
class WorkOrder extends Model
{
    /** @use HasFactory<WorkOrderFactory> */
    use HasFactory, HasUuids;

    /** @var array<string, mixed> */
    protected $attributes = [
        'status' => 'new',
        'priority' => 'normal',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'number' => 'integer',
            'status' => WorkOrderStatus::class,
            'priority' => WorkOrderPriority::class,
            'scheduled_on' => 'date',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    /** Shown to people, e.g. "WO-00012"; unique within the organization. */
    public function reference(): string
    {
        return 'WO-'.str_pad((string) $this->number, 5, '0', STR_PAD_LEFT);
    }

    public function isOpen(): bool
    {
        return $this->status->isOpen();
    }

    /** @param  Builder<self>  $query */
    public function scopeOpen(Builder $query): void
    {
        $query->whereIn('status', WorkOrderStatus::openValues());
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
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

    /** @return BelongsTo<User, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to_user_id');
    }

    /** @return HasMany<WorkOrderLog, $this> */
    public function logs(): HasMany
    {
        return $this->hasMany(WorkOrderLog::class);
    }

    /** @return HasMany<Document, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(Document::class);
    }
}
