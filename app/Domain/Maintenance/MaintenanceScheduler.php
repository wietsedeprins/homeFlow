<?php

namespace App\Domain\Maintenance;

use App\Domain\Maintenance\Enums\MaintenanceTaskStatus;
use App\Models\MaintenancePlan;
use App\Models\MaintenanceTask;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Keeps exactly one open task per active plan (ADR 0011). Safe to run any number of times and
 * concurrently: the plan row is locked and a partial unique index allows only one planned task
 * per plan, so retries of the scheduler never create duplicates.
 */
class MaintenanceScheduler
{
    /** Creates the open task of the plan if it has none. Returns the open task, if any. */
    public function ensureOpenTask(MaintenancePlan $plan): ?MaintenanceTask
    {
        try {
            return DB::transaction(function () use ($plan) {
                $locked = MaintenancePlan::query()->whereKey($plan->id)->lockForUpdate()->first();

                if ($locked === null || ! $locked->is_active || $locked->next_due_on === null) {
                    return null;
                }

                $open = MaintenanceTask::query()->where('maintenance_plan_id', $locked->id)->planned()->first();
                if ($open !== null) {
                    return $open;
                }

                $task = new MaintenanceTask;
                $task->maintenance_plan_id = $locked->id;
                $task->property_id = $locked->property_id;
                $task->due_on = $locked->next_due_on;
                $task->status = MaintenanceTaskStatus::Planned;
                $task->save();

                return $task;
            });
        } catch (UniqueConstraintViolationException) {
            // Another run created it at the same moment.
            return MaintenanceTask::query()->where('maintenance_plan_id', $plan->id)->planned()->first();
        }
    }

    /**
     * Safety net for the daily scheduler: active plans without an open task get one.
     *
     * @return int Number of tasks created.
     */
    public function generateMissing(): int
    {
        $created = 0;

        MaintenancePlan::query()
            ->active()
            ->whereNotNull('next_due_on')
            ->whereDoesntHave('openTask')
            ->orderBy('id')
            ->each(function (MaintenancePlan $plan) use (&$created) {
                if ($this->ensureOpenTask($plan)?->wasRecentlyCreated === true) {
                    $created++;
                }
            });

        return $created;
    }
}
