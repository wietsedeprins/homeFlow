<?php

namespace App\Http\Controllers\Maintenance;

use App\Domain\Documents\DocumentAccess;
use App\Domain\Maintenance\Actions\ProgressMaintenance;
use App\Domain\Maintenance\Actions\SaveMaintenancePlan;
use App\Domain\Maintenance\Enums\IntervalUnit;
use App\Http\Controllers\Controller;
use App\Http\Requests\Maintenance\CompleteMaintenanceTaskRequest;
use App\Http\Requests\Maintenance\MaintenancePlanRequest;
use App\Models\Asset;
use App\Models\Document;
use App\Models\MaintenancePlan;
use App\Models\MaintenanceTask;
use App\Models\Property;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Maintenance plans and tasks of a property (ADR 0011). Scoped bindings: a plan or task of another
 * property gives 404. Access follows the property (MaintenancePlanPolicy, MaintenanceTaskPolicy).
 */
class MaintenanceController extends Controller
{
    public function create(Request $request, Property $property): Response
    {
        Gate::authorize('create', [MaintenancePlan::class, $property]);

        $assetId = $request->query('asset');

        return Inertia::render('Maintenance/PlanForm', [
            'property' => ['id' => $property->id, 'name' => $property->name],
            'plan' => null,
            'defaultAssetId' => is_string($assetId) ? $assetId : null,
            ...$this->formOptions($property, null),
        ]);
    }

    public function store(MaintenancePlanRequest $request, Property $property, SaveMaintenancePlan $save): RedirectResponse
    {
        $plan = $save->create($this->user($request), $property, $request->details(), $request->assetId(), $request->dueOn());

        return redirect()->route('properties.maintenance-plans.show', [$property, $plan])->with('success', 'Het onderhoudsplan is aangemaakt.');
    }

    public function show(Property $property, MaintenancePlan $maintenancePlan): Response
    {
        Gate::authorize('view', $maintenancePlan);
        $plan = $maintenancePlan->load('asset');

        return Inertia::render('Maintenance/Plan', [
            'property' => ['id' => $property->id, 'name' => $property->name],
            'plan' => [
                'id' => $plan->id,
                'title' => $plan->title,
                'description' => $plan->description,
                'frequency' => $plan->frequencyLabel(),
                'nextDueOn' => $plan->next_due_on?->toDateString(),
                'isActive' => $plan->is_active,
                'stoppedAt' => $plan->stopped_at?->toIso8601String(),
                'asset' => $plan->asset === null ? null : ['id' => $plan->asset->id, 'name' => $plan->asset->name],
            ],
            'tasks' => array_values($plan->tasks()->orderByDesc('due_on')->get()->map(fn (MaintenanceTask $task) => self::taskSummary($task, $plan))->all()),
            'can' => [
                'update' => Gate::allows('update', $plan),
                'stop' => Gate::allows('stop', $plan),
            ],
        ]);
    }

    public function edit(Property $property, MaintenancePlan $maintenancePlan): Response
    {
        Gate::authorize('update', $maintenancePlan);
        $plan = $maintenancePlan;

        return Inertia::render('Maintenance/PlanForm', [
            'property' => ['id' => $property->id, 'name' => $property->name],
            'plan' => [
                'id' => $plan->id,
                'title' => $plan->title,
                'description' => $plan->description ?? '',
                'interval_unit' => $plan->interval_unit->value ?? '',
                'interval_value' => $plan->interval_value === null ? '' : (string) $plan->interval_value,
                'due_on' => $plan->next_due_on?->toDateString() ?? '',
                'asset_id' => $plan->asset_id ?? '',
            ],
            'defaultAssetId' => null,
            ...$this->formOptions($property, $plan),
        ]);
    }

    public function update(MaintenancePlanRequest $request, Property $property, MaintenancePlan $maintenancePlan, SaveMaintenancePlan $save): RedirectResponse
    {
        $save->update($this->user($request), $maintenancePlan, $request->details(), $request->assetId(), $request->dueOn());

        return redirect()->route('properties.maintenance-plans.show', [$property, $maintenancePlan])->with('success', 'Het onderhoudsplan is bijgewerkt.');
    }

    public function stop(Request $request, Property $property, MaintenancePlan $maintenancePlan, ProgressMaintenance $progress): RedirectResponse
    {
        Gate::authorize('stop', $maintenancePlan);

        $progress->stop($this->user($request), $maintenancePlan);

        return redirect()->route('properties.maintenance-plans.show', [$property, $maintenancePlan])->with('success', 'Het onderhoudsplan is stopgezet. De historiek blijft bewaard.');
    }

    public function task(Request $request, Property $property, MaintenanceTask $maintenanceTask, DocumentAccess $documents): Response
    {
        Gate::authorize('view', $maintenanceTask);
        $task = $maintenanceTask->load(['plan.asset', 'completedByOrganization']);
        $plan = $task->plan;
        $user = $this->user($request);

        return Inertia::render('Maintenance/Task', [
            'property' => ['id' => $property->id, 'name' => $property->name],
            'task' => [
                ...self::taskSummary($task, $plan),
                'notes' => $task->notes,
                'completedBy' => $task->completedByOrganization !== null ? $task->completedByOrganization->name : ($task->completed_by_user_id !== null ? 'Eigenaar' : null),
                'plan' => [
                    'id' => $plan->id,
                    'frequency' => $plan->frequencyLabel(),
                    'nextDueOn' => $plan->next_due_on?->toDateString(),
                    'asset' => $plan->asset === null ? null : ['id' => $plan->asset->id, 'name' => $plan->asset->name],
                ],
            ],
            'documents' => array_values($documents->visible($user, $property)
                ->where('maintenance_task_id', $task->id)
                ->orderByDesc('created_at')
                ->get()
                ->map(fn (Document $document) => $document->toSummary())
                ->all()),
            'can' => [
                'complete' => Gate::allows('complete', $task),
                'cancel' => Gate::allows('cancel', $task),
                'attachDocument' => Gate::allows('attachDocument', $task),
            ],
        ]);
    }

    public function complete(CompleteMaintenanceTaskRequest $request, Property $property, MaintenanceTask $maintenanceTask, ProgressMaintenance $progress): RedirectResponse
    {
        $progress->complete($this->user($request), $maintenanceTask, $request->completedOn(), $request->notes());

        return redirect()->route('properties.maintenance-tasks.show', [$property, $maintenanceTask])->with('success', 'Het onderhoud is als uitgevoerd gemarkeerd.');
    }

    public function cancel(Request $request, Property $property, MaintenanceTask $maintenanceTask, ProgressMaintenance $progress): RedirectResponse
    {
        Gate::authorize('cancel', $maintenanceTask);

        $progress->cancel($this->user($request), $maintenanceTask);

        return redirect()->route('properties.maintenance-tasks.show', [$property, $maintenanceTask])->with('success', 'De taak is geannuleerd.');
    }

    /**
     * Open tasks of the property, soonest first, for the property page.
     *
     * @return list<array<string, mixed>>
     */
    public static function openTasks(Property $property, ?Asset $asset = null): array
    {
        $tasks = MaintenanceTask::query()
            ->with('plan')
            ->where('property_id', $property->id)
            ->planned()
            ->when($asset !== null, fn ($q) => $q->whereHas('plan', fn ($p) => $p->where('asset_id', $asset?->id)))
            ->orderBy('due_on')
            ->get();

        return array_values($tasks->map(fn (MaintenanceTask $task) => self::taskSummary($task, $task->plan))->all());
    }

    /**
     * @return array<string, mixed>
     */
    private static function taskSummary(MaintenanceTask $task, MaintenancePlan $plan): array
    {
        return [
            'id' => $task->id,
            'title' => $plan->title,
            'dueOn' => $task->due_on->toDateString(),
            'status' => $task->status->value,
            'statusLabel' => $task->status->label(),
            'isOverdue' => $task->isOverdue(),
            'completedOn' => $task->completed_on?->toDateString(),
            'frequency' => $plan->frequencyLabel(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formOptions(Property $property, ?MaintenancePlan $plan): array
    {
        $assets = $property->assets()
            ->where(fn ($query) => $query->whereNull('archived_at')->when($plan?->asset_id !== null, fn ($q) => $q->orWhere('id', $plan?->asset_id)))
            ->orderBy('name')
            ->get();

        return [
            'unitOptions' => IntervalUnit::options(),
            'assetOptions' => array_values($assets->map(fn (Asset $asset) => ['value' => $asset->id, 'label' => $asset->name])->all()),
        ];
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
