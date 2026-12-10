<?php

namespace App\Domain\Maintenance\Actions;

use App\Domain\Access\PropertyAccess;
use App\Domain\Maintenance\MaintenanceScheduler;
use App\Models\MaintenancePlan;
use App\Models\MaintenanceTask;
use App\Models\Property;
use App\Models\User;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Create and change maintenance plans. Authorization happens before (MaintenancePlanPolicy).
 */
class SaveMaintenancePlan
{
    public function __construct(
        private readonly PropertyAccess $access,
        private readonly AuditLogger $audit,
        private readonly MaintenanceScheduler $scheduler,
    ) {}

    /**
     * @param  array<string, mixed>  $details  title, description, interval_value, interval_unit (validated).
     */
    public function create(User $actor, Property $property, array $details, ?string $assetId, Carbon $firstDueOn): MaintenancePlan
    {
        $organization = $this->access->actingOrganization($actor, $property);

        $plan = DB::transaction(function () use ($actor, $property, $details, $assetId, $firstDueOn, $organization) {
            $plan = new MaintenancePlan($details);
            $plan->property_id = $property->id;
            $plan->asset_id = $assetId;
            $plan->next_due_on = $firstDueOn;
            $plan->created_by_user_id = $actor->id;
            $plan->created_by_organization_id = $organization?->id;
            $plan->save();

            $this->audit->record(AuditEvent::MAINTENANCE_PLAN_CREATED, $actor, $organization, $plan, [
                'property_id' => $property->id,
                'asset_id' => $assetId,
                'interval' => $plan->frequencyLabel(),
            ]);

            return $plan;
        });

        $this->scheduler->ensureOpenTask($plan);

        return $plan;
    }

    /**
     * @param  array<string, mixed>  $details  title, description, interval_value, interval_unit (validated).
     */
    public function update(User $actor, MaintenancePlan $plan, array $details, ?string $assetId, Carbon $nextDueOn): MaintenancePlan
    {
        DB::transaction(function () use ($actor, $plan, $details, $assetId, $nextDueOn) {
            $plan->fill($details);
            $plan->asset_id = $assetId;
            $plan->next_due_on = $nextDueOn;
            $changed = array_keys($plan->getDirty());

            if ($changed === []) {
                return;
            }

            $plan->save();

            // The open task follows a changed date; a new date gets a new reminder.
            $open = MaintenanceTask::query()->where('maintenance_plan_id', $plan->id)->planned()->lockForUpdate()->first();
            if ($open !== null && ! $open->due_on->isSameDay($nextDueOn)) {
                $open->due_on = $nextDueOn;
                $open->reminder_sent_at = null;
                $open->overdue_reminder_sent_at = null;
                $open->save();
            }

            $this->audit->record(AuditEvent::MAINTENANCE_PLAN_UPDATED, $actor, $this->access->actingOrganization($actor, $plan->property), $plan, [
                'property_id' => $plan->property_id,
                'fields' => $changed,
            ]);
        });

        return $plan;
    }
}
