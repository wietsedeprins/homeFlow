<?php

namespace App\Models;

use App\Domain\WorkOrders\Enums\WorkOrderLogType;
use App\Domain\WorkOrders\Enums\WorkOrderStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One entry in the history of a work order (WO-007). Append only; internal to the organization.
 *
 * @property string $id
 * @property string $work_order_id
 * @property string|null $user_id
 * @property WorkOrderLogType $type
 * @property WorkOrderStatus|null $from_status
 * @property WorkOrderStatus|null $to_status
 * @property string|null $assigned_user_id
 * @property string|null $body
 * @property list<string>|null $changes
 * @property Carbon $created_at
 * @property-read User|null $user
 * @property-read User|null $assignedUser
 */
class WorkOrderLog extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    /** @var list<string> */
    protected $guarded = ['*'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => WorkOrderLogType::class,
            'from_status' => WorkOrderStatus::class,
            'to_status' => WorkOrderStatus::class,
            'changes' => 'array',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function assignedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_user_id');
    }
}
