<?php

use App\Domain\Access\Enums\AccessPermission;
use App\Domain\Maintenance\MaintenanceReminders;
use App\Domain\Maintenance\MaintenanceScheduler;
use App\Domain\Maintenance\Notifications\MaintenanceReminderNotification;
use App\Domain\Organizations\Enums\OrganizationRole;
use App\Models\Asset;
use App\Models\AuditLog;
use App\Models\Document;
use App\Models\MaintenancePlan;
use App\Models\MaintenanceTask;
use App\Models\Organization;
use App\Models\PropertyMembership;
use App\Models\PropertyOwnership;
use App\Models\User;
use App\Support\Audit\AuditEvent;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Sprint 7: maintenance plans, tasks, scheduler and reminders (ADR 0011).
 */

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-03-10 10:00:00'));
    [$this->property, $this->owner] = propertyWithOwner();
    $this->asset = Asset::factory()->for($this->property)->create(['name' => 'Ketel']);
    $this->url = "/properties/{$this->property->id}";
    $this->company = Organization::factory()->create();
});

function planInput(array $overrides = []): array
{
    return [
        'title' => 'Onderhoud ketel',
        'interval_unit' => 'year',
        'interval_value' => '1',
        'due_on' => '2026-04-01',
        'asset_id' => test()->asset->id,
        ...$overrides,
    ];
}

function createPlan(User $user, array $overrides = []): MaintenancePlan
{
    test()->actingAs($user)->post(test()->url.'/maintenance-plans', planInput($overrides))->assertSessionHasNoErrors()->assertRedirect();

    return MaintenancePlan::query()->latest()->firstOrFail();
}

function openTask(MaintenancePlan $plan): MaintenanceTask
{
    return MaintenanceTask::query()->where('maintenance_plan_id', $plan->id)->planned()->sole();
}

describe('plans and tasks', function () {
    it('creates a plan with its first task, chosen by the user, with audit', function () {
        $plan = createPlan($this->owner);

        $task = openTask($plan);
        expect($plan->property_id)->toBe($this->property->id)
            ->and($plan->asset_id)->toBe($this->asset->id)
            ->and($plan->frequencyLabel())->toBe('Elk jaar')
            ->and($task->due_on->toDateString())->toBe('2026-04-01')
            ->and(AuditLog::query()->where('event', AuditEvent::MAINTENANCE_PLAN_CREATED)->count())->toBe(1);

        $this->actingAs($this->owner)->get($this->url)->assertInertia(fn (Assert $page) => $page
            ->has('maintenanceTasks', 1)
            ->where('maintenanceTasks.0.title', 'Onderhoud ketel')
            ->where('can.createMaintenancePlan', true));
        $this->actingAs($this->owner)->get("{$this->url}/assets/{$this->asset->id}")
            ->assertInertia(fn (Assert $page) => $page->has('maintenanceTasks', 1));
    });

    it('validates the plan', function (array $input, string $field) {
        $this->actingAs($this->owner)->post("{$this->url}/maintenance-plans", planInput($input))->assertSessionHasErrors($field);

        expect(MaintenancePlan::query()->count())->toBe(0);
    })->with([
        'no title' => [['title' => ''], 'title'],
        'weeks are not supported' => [['interval_unit' => 'week'], 'interval_unit'],
        'no interval number' => [['interval_value' => ''], 'interval_value'],
        'zero' => [['interval_value' => '0'], 'interval_value'],
        'too many' => [['interval_value' => '121'], 'interval_value'],
        'no date' => [['due_on' => ''], 'due_on'],
        'far future' => [['due_on' => '2060-01-01'], 'due_on'],
    ]);

    it('links plans only to installations of the same property that are in use', function () {
        [$otherProperty] = propertyWithOwner($this->owner);
        $foreign = Asset::factory()->for($otherProperty)->create();
        $archived = Asset::factory()->for($this->property)->archived()->create();

        $this->actingAs($this->owner)->post("{$this->url}/maintenance-plans", planInput(['asset_id' => $foreign->id]))->assertSessionHasErrors('asset_id');
        $this->actingAs($this->owner)->post("{$this->url}/maintenance-plans", planInput(['asset_id' => $archived->id]))->assertSessionHasErrors('asset_id');
        $this->actingAs($this->owner)->post("{$this->url}/maintenance-plans", planInput(['asset_id' => '']))->assertSessionHasNoErrors();

        expect(MaintenancePlan::query()->sole()->asset_id)->toBeNull();
    });

    it('computes the next date from the day it was done, with notes but no notes in the log', function () {
        $plan = createPlan($this->owner);
        $task = openTask($plan);

        $this->actingAs($this->owner)->post("{$this->url}/maintenance-tasks/{$task->id}/complete", [
            'completed_on' => '2026-03-08',
            'notes' => 'Brander gereinigd, code GEHEIM',
        ])->assertRedirect();

        $task->refresh();
        $next = openTask($plan);
        expect($task->status->value)->toBe('completed')
            ->and($task->completed_on->toDateString())->toBe('2026-03-08')
            ->and($task->notes)->toBe('Brander gereinigd, code GEHEIM')
            ->and($next->due_on->toDateString())->toBe('2027-03-08')
            ->and($plan->fresh()->next_due_on->toDateString())->toBe('2027-03-08')
            ->and(json_encode(AuditLog::query()->where('event', AuditEvent::MAINTENANCE_TASK_COMPLETED)->sole()->metadata))->not->toContain('GEHEIM');
    });

    it('handles month ends without overflowing', function () {
        $plan = createPlan($this->owner, ['interval_unit' => 'month', 'interval_value' => '1', 'due_on' => '2026-01-31']);

        $this->actingAs($this->owner)->post("{$this->url}/maintenance-tasks/".openTask($plan)->id.'/complete', ['completed_on' => '2026-01-31']);

        expect(openTask($plan)->due_on->toDateString())->toBe('2026-02-28');
    });

    it('cancels a task: the next date counts from the planned date', function () {
        $plan = createPlan($this->owner, ['interval_unit' => 'month', 'interval_value' => '6']);

        $this->actingAs($this->owner)->post("{$this->url}/maintenance-tasks/".openTask($plan)->id.'/cancel')->assertRedirect();

        expect(openTask($plan)->due_on->toDateString())->toBe('2026-10-01')
            ->and(MaintenanceTask::query()->where('status', 'cancelled')->count())->toBe(1);
    });

    it('ends a one-off plan after its task', function () {
        $plan = createPlan($this->owner, ['interval_unit' => '', 'interval_value' => '']);
        expect($plan->frequencyLabel())->toBe('Eenmalig');

        $this->actingAs($this->owner)->post("{$this->url}/maintenance-tasks/".openTask($plan)->id.'/complete', ['completed_on' => '2026-03-10']);

        $plan->refresh();
        expect($plan->is_active)->toBeFalse()
            ->and($plan->next_due_on)->toBeNull()
            ->and(MaintenanceTask::query()->planned()->count())->toBe(0);
        $this->actingAs($this->owner)->put("{$this->url}/maintenance-plans/{$plan->id}", planInput())->assertForbidden();
    });

    it('moves the open task when the next date changes', function () {
        $plan = createPlan($this->owner);

        $this->actingAs($this->owner)->put("{$this->url}/maintenance-plans/{$plan->id}", planInput(['due_on' => '2026-05-15']))->assertRedirect();

        expect(openTask($plan)->due_on->toDateString())->toBe('2026-05-15')
            ->and(MaintenanceTask::query()->count())->toBe(1);
    });

    it('stops a plan: open task cancelled, no new tasks, history kept', function () {
        $plan = createPlan($this->owner);

        $this->actingAs($this->owner)->post("{$this->url}/maintenance-plans/{$plan->id}/stop")->assertRedirect();

        expect($plan->fresh()->is_active)->toBeFalse()
            ->and(MaintenanceTask::query()->planned()->count())->toBe(0)
            ->and(app(MaintenanceScheduler::class)->generateMissing())->toBe(0);
    });

    it('rejects completing in the future and completing twice', function () {
        $task = openTask(createPlan($this->owner));
        $url = "{$this->url}/maintenance-tasks/{$task->id}/complete";

        $this->actingAs($this->owner)->post($url, ['completed_on' => '2026-03-11'])->assertSessionHasErrors('completed_on');
        $this->actingAs($this->owner)->post($url, ['completed_on' => '2026-03-10'])->assertRedirect();
        $this->actingAs($this->owner)->post($url, ['completed_on' => '2026-03-10'])->assertForbidden();

        expect(MaintenanceTask::query()->where('status', 'completed')->count())->toBe(1)
            ->and(MaintenanceTask::query()->planned()->count())->toBe(1);
    });

    it('attaches documents to a task of the same property only', function () {
        Storage::fake('documents');
        $task = openTask(createPlan($this->owner));
        [$otherProperty, $otherOwner] = propertyWithOwner();
        $foreignTask = openTask(createPlan($this->owner));
        $foreignTask->forceFill(['property_id' => $otherProperty->id]);
        $pdf = fn () => UploadedFile::fake()->createWithContent('factuur.pdf', "%PDF-1.4\n%%EOF\n");

        $this->actingAs($this->owner)->post("{$this->url}/documents", ['file' => $pdf(), 'title' => 'Factuur', 'maintenance_task_id' => $task->id])->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->post("{$this->url}/documents", ['file' => $pdf(), 'title' => 'Andere', 'maintenance_task_id' => '00000000-0000-4000-8000-000000000000'])->assertSessionHasErrors('maintenance_task_id');

        expect(Document::query()->sole()->maintenance_task_id)->toBe($task->id);
        $this->actingAs($this->owner)->get("{$this->url}/maintenance-tasks/{$task->id}")
            ->assertInertia(fn (Assert $page) => $page->component('Maintenance/Task')->has('documents', 1)->where('can.attachDocument', true));
    });
});

describe('scheduler', function () {
    it('never creates a second open task, however often it runs', function () {
        $plan = createPlan($this->owner);
        $scheduler = app(MaintenanceScheduler::class);

        expect($scheduler->generateMissing())->toBe(0)
            ->and($scheduler->generateMissing())->toBe(0);
        $scheduler->ensureOpenTask($plan);
        $scheduler->ensureOpenTask($plan);

        expect(MaintenanceTask::query()->count())->toBe(1);
    });

    it('creates a missing task for an active plan (safety net)', function () {
        $plan = createPlan($this->owner);
        openTask($plan)->delete();

        expect(app(MaintenanceScheduler::class)->generateMissing())->toBe(1)
            ->and(app(MaintenanceScheduler::class)->generateMissing())->toBe(0)
            ->and(openTask($plan)->due_on->toDateString())->toBe('2026-04-01');
    });

    it('refuses a second open task at database level', function () {
        $plan = createPlan($this->owner);
        $task = new MaintenanceTask;
        $task->maintenance_plan_id = $plan->id;
        $task->property_id = $plan->property_id;
        $task->due_on = today();
        $task->save();
    })->throws(UniqueConstraintViolationException::class);

    it('runs as an artisan command', function () {
        createPlan($this->owner);

        $this->artisan('maintenance:run')->assertSuccessful();
    });
});

describe('reminders', function () {
    beforeEach(function () {
        Notification::fake();
        $this->coOwner = User::factory()->create();
        PropertyOwnership::factory()->for($this->property)->for($this->coOwner)->create();
        $this->resident = User::factory()->create();
        PropertyMembership::factory()->for($this->property)->for($this->resident)->create();
    });

    it('mails the owners once, 14 days before, and never twice on retries', function () {
        createPlan($this->owner, ['due_on' => '2026-03-24']);
        createPlan($this->owner, ['title' => 'Later', 'due_on' => '2026-03-25']);

        $first = app(MaintenanceReminders::class)->send();
        $again = app(MaintenanceReminders::class)->send();

        expect($first)->toBe(['upcoming' => 1, 'overdue' => 0])
            ->and($again)->toBe(['upcoming' => 0, 'overdue' => 0]);
        Notification::assertSentTo([$this->owner, $this->coOwner], MaintenanceReminderNotification::class, fn ($n) => ! $n->overdue);
        Notification::assertNotSentTo($this->resident, MaintenanceReminderNotification::class);
        Notification::assertCount(2);
    });

    it('sends one follow-up when a task is 7 days overdue', function () {
        createPlan($this->owner, ['due_on' => '2026-03-03']);

        app(MaintenanceReminders::class)->send();
        app(MaintenanceReminders::class)->send();

        Notification::assertSentTo($this->owner, MaintenanceReminderNotification::class, fn ($n) => $n->overdue);
        Notification::assertCount(2);
    });

    it('does not remind for archived properties, archived installations or stopped plans', function (string $case) {
        $plan = createPlan($this->owner, ['due_on' => '2026-03-20']);
        match ($case) {
            'archived property' => $this->property->forceFill(['status' => 'archived', 'archived_at' => now()])->save(),
            'archived installation' => $this->asset->forceFill(['archived_at' => now()])->save(),
            'stopped plan' => $this->actingAs($this->owner)->post("{$this->url}/maintenance-plans/{$plan->id}/stop"),
        };

        app(MaintenanceReminders::class)->send();

        Notification::assertNothingSent();
    })->with(['archived property', 'archived installation', 'stopped plan']);

    it('sends a new reminder after the date was moved', function () {
        $plan = createPlan($this->owner, ['due_on' => '2026-03-20']);
        app(MaintenanceReminders::class)->send();

        $this->actingAs($this->owner)->put("{$this->url}/maintenance-plans/{$plan->id}", planInput(['due_on' => '2026-03-22']));
        app(MaintenanceReminders::class)->send();

        Notification::assertSentToTimes($this->owner, MaintenanceReminderNotification::class, 2);
    });

    it('builds a mail without legal claims and with a link to the task', function () {
        $task = openTask(createPlan($this->owner));

        $mail = (new MaintenanceReminderNotification($task, false))->toMail($this->owner);

        expect($mail->subject)->toBe('Onderhoud gepland: Onderhoud ketel')
            ->and($mail->actionUrl)->toEndWith("/maintenance-tasks/{$task->id}")
            ->and(implode(' ', $mail->introLines).implode(' ', $mail->outroLines))->not->toContain('wettelijk')
            ->not->toContain($this->property->street);
    });
});

describe('access', function () {
    it('lets a company with an edit grant plan and complete, recorded for history', function () {
        $manager = memberOf($this->company, OrganizationRole::Manager);
        shareWith($this->property, $this->company, AccessPermission::Edit);

        $plan = createPlan($manager);
        $this->actingAs($manager)->post("{$this->url}/maintenance-tasks/".openTask($plan)->id.'/complete', ['completed_on' => '2026-03-10'])->assertRedirect();

        expect($plan->created_by_organization_id)->toBe($this->company->id)
            ->and(MaintenanceTask::query()->where('status', 'completed')->sole()->completed_by_organization_id)->toBe($this->company->id);
    });

    it('lets residents and view-only companies only read', function (string $who) {
        $plan = createPlan($this->owner);
        $task = openTask($plan);
        if ($who === 'resident') {
            $user = User::factory()->create();
            PropertyMembership::factory()->for($this->property)->for($user)->create();
        } else {
            $user = memberOf($this->company, $who === 'viewer role' ? OrganizationRole::Viewer : OrganizationRole::Manager);
            shareWith($this->property, $this->company, $who === 'viewer role' ? AccessPermission::Edit : AccessPermission::View);
        }

        $this->actingAs($user)->get("{$this->url}/maintenance-plans/{$plan->id}")->assertOk()->assertInertia(fn (Assert $page) => $page->where('can.update', false));
        $this->actingAs($user)->get("{$this->url}/maintenance-tasks/{$task->id}")->assertOk()->assertInertia(fn (Assert $page) => $page->where('can.complete', false));
        $this->actingAs($user)->get("{$this->url}/maintenance-plans/create")->assertForbidden();
        $this->actingAs($user)->post("{$this->url}/maintenance-plans", planInput())->assertForbidden();
        $this->actingAs($user)->put("{$this->url}/maintenance-plans/{$plan->id}", planInput())->assertForbidden();
        $this->actingAs($user)->post("{$this->url}/maintenance-plans/{$plan->id}/stop")->assertForbidden();
        $this->actingAs($user)->post("{$this->url}/maintenance-tasks/{$task->id}/complete", ['completed_on' => '2026-03-10'])->assertForbidden();
        $this->actingAs($user)->post("{$this->url}/maintenance-tasks/{$task->id}/cancel")->assertForbidden();

        expect($task->fresh()->isPlanned())->toBeTrue();
    })->with(['resident', 'view grant', 'viewer role']);

    it('gives technicians, other organizations and strangers a 404', function (string $who) {
        $plan = createPlan($this->owner);
        $task = openTask($plan);
        $user = match ($who) {
            'technician' => memberOf($this->company, OrganizationRole::Technician),
            'other organization' => memberOf(Organization::factory()->create(), OrganizationRole::Owner),
            'stranger' => User::factory()->create(),
        };
        shareWith($this->property, $this->company, AccessPermission::Edit);

        $this->actingAs($user)->get("{$this->url}/maintenance-plans/{$plan->id}")->assertNotFound();
        $this->actingAs($user)->get("{$this->url}/maintenance-tasks/{$task->id}")->assertNotFound();
        $this->actingAs($user)->post("{$this->url}/maintenance-plans", planInput())->assertNotFound();
        $this->actingAs($user)->post("{$this->url}/maintenance-tasks/{$task->id}/complete", ['completed_on' => '2026-03-10'])->assertNotFound();
        $this->actingAs($user)->post("{$this->url}/maintenance-tasks/{$task->id}/cancel")->assertNotFound();
    })->with(['technician', 'other organization', 'stranger']);

    it('returns 404 for plans and tasks requested through another property', function () {
        $plan = createPlan($this->owner);
        [$otherProperty] = propertyWithOwner($this->owner);

        $this->actingAs($this->owner)->get("/properties/{$otherProperty->id}/maintenance-plans/{$plan->id}")->assertNotFound();
        $this->actingAs($this->owner)->post("/properties/{$otherProperty->id}/maintenance-tasks/".openTask($plan)->id.'/complete', ['completed_on' => '2026-03-10'])->assertNotFound();
    });

    it('stops a company on the next request after the grant is revoked', function () {
        $manager = memberOf($this->company, OrganizationRole::Manager);
        $grant = shareWith($this->property, $this->company, AccessPermission::Edit);
        $task = openTask(createPlan($manager));

        $this->actingAs($this->owner)->delete("{$this->url}/access-grants/{$grant->id}");

        $this->actingAs($manager)->get("{$this->url}/maintenance-tasks/{$task->id}")->assertNotFound();
        $this->actingAs($manager)->post("{$this->url}/maintenance-tasks/{$task->id}/complete", ['completed_on' => '2026-03-10'])->assertNotFound();
    });

    it('makes maintenance read only on an archived property', function () {
        $task = openTask(createPlan($this->owner));
        $this->actingAs($this->owner)->post("{$this->url}/archive");

        $this->actingAs($this->owner)->get("{$this->url}/maintenance-tasks/{$task->id}")->assertOk();
        $this->actingAs($this->owner)->post("{$this->url}/maintenance-plans", planInput())->assertForbidden();
        $this->actingAs($this->owner)->post("{$this->url}/maintenance-tasks/{$task->id}/complete", ['completed_on' => '2026-03-10'])->assertForbidden();
    });
});
