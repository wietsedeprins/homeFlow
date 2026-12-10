<?php

namespace App\Domain\Maintenance\Actions;

use App\Domain\Access\PropertyAccess;
use App\Domain\Maintenance\Enums\MaintenanceTaskStatus;
use App\Domain\Maintenance\MaintenanceScheduler;
use App\Models\MaintenancePlan;
use App\Models\MaintenanceTask;
use App\Models\User;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Complete or cancel a task, or stop a plan (ADR 0011). After completing, the next date counts
 * from the day it was done; after cancelling, from the planned date (that occurrence is
 * skipped). A one-off plan ends after its task. Authorization: MaintenanceTaskPolicy and
 * MaintenancePlanPolicy.
 */
class ProgressMaintenance
{
    public function __construct(
        private readonly PropertyAccess $access,
        private readonly AuditLogger $audit,
        private readonly MaintenanceScheduler $scheduler,
    ) {}

    public function complete(User $actor, MaintenanceTask $task, Carbon $completedOn, ?string $notes): void
    {
        $organization = $this->access->actingOrganization($actor, $task->property);

        $plan = DB::transaction(function () use ($actor, $task, $completedOn, $notes, $organization) {
            $locked = $this->lockPlanned($task);
            if ($locked === null) {
                return null;
            }

            $locked->status = MaintenanceTaskStatus::Completed;
            $locked->completed_on = $completedOn;
            $locked->notes = $notes;
            $locked->completed_by_user_id = $actor->id;
            $locked->completed_by_organization_id = $organization?->id;
            $locked->save();

            $plan = $locked->plan;
            $this->moveOn($plan, $plan->nextAfter($completedOn));

            // No notes in the log: they can contain personal details.
            $this->audit->record(AuditEvent::MAINTENANCE_TASK_COMPLETED, $actor, $organization, $locked, [
                'property_id' => $locked->property_id,
                'maintenance_plan_id' => $plan->id,
                'next_due_on' => $plan->next_due_on?->toDateString(),
            ]);

            return $plan;
        });

        if ($plan !== null) {
            $this->scheduler->ensureOpenTask($plan);
        }
    }

    public function cancel(User $actor, MaintenanceTask $task): void
    {
        $plan = DB::transaction(function () use ($actor, $task) {
            $locked = $this->lockPlanned($task);
            if ($locked === null) {
                return null;
            }

            $this->markCancelled($actor, $locked);
            $plan = $locked->plan;
            $this->moveOn($plan, $plan->nextAfter($locked->due_on));

            $this->audit->record(AuditEvent::MAINTENANCE_TASK_CANCELLED, $actor, $this->access->actingOrganization($actor, $locked->property), $locked, [
                'property_id' => $locked->property_id,
                'maintenance_plan_id' => $plan->id,
                'next_due_on' => $plan->next_due_on?->toDateString(),
            ]);

            return $plan;
        });

        if ($plan !== null) {
            $this->scheduler->ensureOpenTask($plan);
        }
    }

    /** Ends the plan: no new tasks, the open one is cancelled. History stays. */
    public function stop(User $actor, MaintenancePlan $plan): void
    {
        DB::transaction(function () use ($actor, $plan) {
            $locked = MaintenancePlan::query()->whereKey($plan->id)->lockForUpdate()->first();
            if ($locked === null || ! $locked->is_active) {
                return;
            }

            $open = MaintenanceTask::query()->where('maintenance_plan_id', $locked->id)->planned()->lockForUpdate()->first();
            if ($open !== null) {
                $this->markCancelled($actor, $open);
            }

            $locked->is_active = false;
            $locked->next_due_on = null;
            $locked->stopped_at = now();
            $locked->save();

            $this->audit->record(AuditEvent::MAINTENANCE_PLAN_STOPPED, $actor, $this->access->actingOrganization($actor, $locked->property), $locked, [
                'property_id' => $locked->property_id,
            ]);
        });

        $plan->refresh();
    }

    /** The task, locked, if it is still planned (a double click does nothing the second time). */
    private function lockPlanned(MaintenanceTask $task): ?MaintenanceTask
    {
        $locked = MaintenanceTask::query()->whereKey($task->id)->lockForUpdate()->first();

        return $locked !== null && $locked->isPlanned() ? $locked : null;
    }

    private function markCancelled(User $actor, MaintenanceTask $task): void
    {
        $task->status = MaintenanceTaskStatus::Cancelled;
        $task->cancelled_at = now();
        $task->cancelled_by_user_id = $actor->id;
        $task->save();
    }

    private function moveOn(MaintenancePlan $plan, ?Carbon $next): void
    {
        $plan->next_due_on = $next;
        if ($next === null) {
            $plan->is_active = false;
        }
        $plan->save();
    }
}
