<?php

namespace App\Domain\WorkOrders\Actions;

use App\Domain\WorkOrders\Enums\WorkOrderLogType;
use App\Domain\WorkOrders\Enums\WorkOrderStatus;
use App\Domain\WorkOrders\Notifications\WorkOrderCompletedNotification;
use App\Models\Organization;
use App\Models\Property;
use App\Models\PropertyOwnership;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderLog;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Every change to a work order (ADR 0012). Authorization happens before (WorkOrderPolicy).
 * Each change locks the row, writes an entry in the work order log (WO-007) and an audit event
 * without titles, notes or reports. Status changes that already happened (double submit) are
 * no-ops.
 */
class ManageWorkOrder
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $details  title, description, priority, scheduled_on (validated).
     */
    public function create(User $actor, Organization $organization, Property $property, array $details, ?string $assetId, ?string $assigneeId): WorkOrder
    {
        return DB::transaction(function () use ($actor, $organization, $property, $details, $assetId, $assigneeId) {
            // Numbers are per organization; the lock keeps them unique and without gaps.
            Organization::query()->whereKey($organization->id)->lockForUpdate()->first();
            $max = WorkOrder::query()->where('organization_id', $organization->id)->max('number');

            $workOrder = new WorkOrder($details);
            $workOrder->organization_id = $organization->id;
            $workOrder->number = (is_numeric($max) ? (int) $max : 0) + 1;
            $workOrder->property_id = $property->id;
            $workOrder->asset_id = $assetId;
            $workOrder->assigned_to_user_id = $assigneeId;
            $workOrder->created_by_user_id = $actor->id;
            $workOrder->status = $workOrder->scheduled_on !== null ? WorkOrderStatus::Scheduled : WorkOrderStatus::New;
            $workOrder->save();

            $this->log($workOrder, $actor, WorkOrderLogType::Created, ['to_status' => $workOrder->status->value]);
            if ($assigneeId !== null) {
                $this->log($workOrder, $actor, WorkOrderLogType::Assigned, ['assigned_user_id' => $assigneeId]);
            }

            $this->audit->record(AuditEvent::WORK_ORDER_CREATED, $actor, $organization, $workOrder, [
                'property_id' => $property->id,
                'asset_id' => $assetId,
                'assigned_to_user_id' => $assigneeId,
                'priority' => $workOrder->priority->value,
                'status' => $workOrder->status->value,
            ]);

            return $workOrder;
        });
    }

    /**
     * @param  array<string, mixed>  $details  title, description, priority, scheduled_on (validated).
     */
    public function update(User $actor, WorkOrder $workOrder, array $details, ?string $assetId): WorkOrder
    {
        return DB::transaction(function () use ($actor, $workOrder, $details, $assetId) {
            $locked = $this->lock($workOrder);
            $locked->fill($details);
            $locked->asset_id = $assetId;

            // Before the work starts, the date decides between "new" and "scheduled".
            if (in_array($locked->status, [WorkOrderStatus::New, WorkOrderStatus::Scheduled], true)) {
                $locked->status = $locked->scheduled_on !== null ? WorkOrderStatus::Scheduled : WorkOrderStatus::New;
            }

            $changed = array_keys($locked->getDirty());
            if ($changed === []) {
                return $locked;
            }

            $from = $workOrder->status;
            $locked->save();

            $this->log($locked, $actor, WorkOrderLogType::Updated, [
                'changes' => $changed,
                ...($from !== $locked->status ? ['from_status' => $from->value, 'to_status' => $locked->status->value] : []),
            ]);
            $this->audit->record(AuditEvent::WORK_ORDER_UPDATED, $actor, $locked->organization, $locked, ['changed' => $changed]);

            return $locked;
        });
    }

    /** Assign to a member of the organization, or unassign with null. The history is kept. */
    public function assign(User $actor, WorkOrder $workOrder, ?string $assigneeId): WorkOrder
    {
        return DB::transaction(function () use ($actor, $workOrder, $assigneeId) {
            $locked = $this->lock($workOrder);
            $previous = $locked->assigned_to_user_id;

            if ($previous === $assigneeId || ! $locked->isOpen()) {
                return $locked;
            }

            $locked->assigned_to_user_id = $assigneeId;
            $locked->save();

            $this->log($locked, $actor, $assigneeId === null ? WorkOrderLogType::Unassigned : WorkOrderLogType::Assigned, [
                'assigned_user_id' => $assigneeId ?? $previous,
            ]);
            $this->audit->record(AuditEvent::WORK_ORDER_ASSIGNED, $actor, $locked->organization, $locked, [
                'from_user_id' => $previous,
                'to_user_id' => $assigneeId,
            ]);

            return $locked;
        });
    }

    public function start(User $actor, WorkOrder $workOrder): WorkOrder
    {
        return $this->transition($actor, $workOrder, WorkOrderStatus::InProgress, function (WorkOrder $locked) {
            $locked->started_at = now();
        }, [WorkOrderStatus::New, WorkOrderStatus::Scheduled]);
    }

    /** Close the work order with an optional report for the owners, who get an e-mail. */
    public function complete(User $actor, WorkOrder $workOrder, ?string $report): WorkOrder
    {
        $completed = $this->transition($actor, $workOrder, WorkOrderStatus::Completed, function (WorkOrder $locked) use ($actor, $report) {
            $locked->completed_at = now();
            $locked->completed_by_user_id = $actor->id;
            $locked->started_at ??= now();
            $locked->report = $report;
        });

        return $completed;
    }

    public function cancel(User $actor, WorkOrder $workOrder): WorkOrder
    {
        return $this->transition($actor, $workOrder, WorkOrderStatus::Cancelled, function (WorkOrder $locked) {
            $locked->cancelled_at = now();
        });
    }

    /** An internal note (organization only; owners and members never see the log). */
    public function addNote(User $actor, WorkOrder $workOrder, string $body): void
    {
        $this->log($workOrder, $actor, WorkOrderLogType::Note, ['body' => $body]);
    }

    /** Record in the history that a photo or document was added (no title or file name). */
    public function documentAdded(User $actor, WorkOrder $workOrder): void
    {
        $this->log($workOrder, $actor, WorkOrderLogType::Document);
    }

    /**
     * @param  callable(WorkOrder): void  $apply
     * @param  list<WorkOrderStatus>|null  $from  allowed current statuses; null = any open status.
     */
    private function transition(User $actor, WorkOrder $workOrder, WorkOrderStatus $to, callable $apply, ?array $from = null): WorkOrder
    {
        return DB::transaction(function () use ($actor, $workOrder, $to, $apply, $from) {
            $locked = $this->lock($workOrder);
            $current = $locked->status;

            if (! $locked->isOpen() || ($from !== null && ! in_array($current, $from, true))) {
                return $locked;
            }

            $locked->status = $to;
            $apply($locked);
            $locked->save();

            $this->log($locked, $actor, WorkOrderLogType::Status, ['from_status' => $current->value, 'to_status' => $to->value]);
            $this->audit->record(AuditEvent::WORK_ORDER_STATUS_CHANGED, $actor, $locked->organization, $locked, [
                'property_id' => $locked->property_id,
                'from' => $current->value,
                'to' => $to->value,
            ]);

            if ($to === WorkOrderStatus::Completed) {
                $this->notifyOwners($locked);
            }

            return $locked;
        });
    }

    private function notifyOwners(WorkOrder $workOrder): void
    {
        $owners = User::query()
            ->whereIn('id', PropertyOwnership::query()->where('property_id', $workOrder->property_id)->current()->select('user_id'))
            ->get()
            ->filter(fn (User $user) => $user->isActive());

        if ($owners->isNotEmpty()) {
            Notification::send($owners, new WorkOrderCompletedNotification($workOrder));
        }
    }

    private function lock(WorkOrder $workOrder): WorkOrder
    {
        return WorkOrder::query()->whereKey($workOrder->id)->lockForUpdate()->firstOrFail();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function log(WorkOrder $workOrder, User $actor, WorkOrderLogType $type, array $attributes = []): void
    {
        $log = new WorkOrderLog;
        $log->forceFill($attributes);
        $log->work_order_id = $workOrder->id;
        $log->user_id = $actor->id;
        $log->type = $type;
        $log->save();
    }
}
