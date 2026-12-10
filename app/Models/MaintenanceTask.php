<?php

namespace App\Models;

use App\Domain\Maintenance\Enums\MaintenanceTaskStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One occurrence of a maintenance plan (ADR 0011): planned, completed or cancelled. Created by
 * MaintenanceScheduler only; everything is set by the actions (nothing mass assignable).
 *
 * @property string $id
 * @property string $maintenance_plan_id
 * @property string $property_id
 * @property Carbon $due_on
 * @property MaintenanceTaskStatus $status
 * @property Carbon|null $completed_on
 * @property string|null $notes
 * @property string|null $completed_by_user_id
 * @property string|null $completed_by_organization_id
 * @property Carbon|null $cancelled_at
 * @property string|null $cancelled_by_user_id
 * @property Carbon|null $reminder_sent_at
 * @property Carbon|null $overdue_reminder_sent_at
 * @property Carbon $created_at
 * @property-read MaintenancePlan $plan
 * @property-read Property $property
 * @property-read Organization|null $completedByOrganization
 */
class MaintenanceTask extends Model
{
    use HasUuids;

    /** @var list<string> */
    protected $guarded = ['*'];

    /** @var array<string, mixed> */
    protected $attributes = [
        'status' => 'planned',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'due_on' => 'date',
            'status' => MaintenanceTaskStatus::class,
            'completed_on' => 'date',
            'cancelled_at' => 'datetime',
            'reminder_sent_at' => 'datetime',
            'overdue_reminder_sent_at' => 'datetime',
        ];
    }

    public function isPlanned(): bool
    {
        return $this->status === MaintenanceTaskStatus::Planned;
    }

    public function isOverdue(): bool
    {
        return $this->isPlanned() && $this->due_on->lt(today());
    }

    /** @param  Builder<self>  $query */
    public function scopePlanned(Builder $query): void
    {
        $query->where('status', MaintenanceTaskStatus::Planned->value);
    }

    /** @return BelongsTo<MaintenancePlan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(MaintenancePlan::class, 'maintenance_plan_id');
    }

    /** @return BelongsTo<Property, $this> */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /** @return BelongsTo<Organization, $this> */
    public function completedByOrganization(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'completed_by_organization_id');
    }

    /** @return HasMany<Document, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(Document::class);
    }
}
