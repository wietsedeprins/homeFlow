<?php

use App\Domain\Access\Enums\AccessPermission;
use App\Domain\Organizations\Enums\OrganizationRole;
use App\Domain\WorkOrders\Notifications\WorkOrderCompletedNotification;
use App\Models\Asset;
use App\Models\AuditLog;
use App\Models\Document;
use App\Models\Organization;
use App\Models\PropertyMembership;
use App\Models\PropertyOwnership;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderLog;
use App\Support\Audit\AuditEvent;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Sprint 8: work orders, assignment, technician view, completion (ADR 0012).
 */

beforeEach(function () {
    Notification::fake();
    Storage::fake('documents');
    [$this->property, $this->owner] = propertyWithOwner();
    $this->asset = Asset::factory()->for($this->property)->create(['name' => 'Warmtepomp', 'serial_number' => 'SN-TEST-1']);
    $this->otherAsset = Asset::factory()->for($this->property)->create(['name' => 'Zonnepanelen']);
    $this->company = Organization::factory()->create(['name' => 'Testinstallaties']);
    $this->grant = shareWith($this->property, $this->company, AccessPermission::Edit);
    $this->manager = memberOf($this->company, OrganizationRole::Manager);
    $this->technician = memberOf($this->company, OrganizationRole::Technician);
    $this->colleague = memberOf($this->company, OrganizationRole::Technician);
    $this->url = "/properties/{$this->property->id}";
});

function workOrderInput(array $overrides = []): array
{
    return [
        'title' => 'Storing warmtepomp',
        'description' => 'Foutcode E12, klant thuis na 14u',
        'priority' => 'high',
        'scheduled_on' => '',
        'asset_id' => test()->asset->id,
        'assigned_to_user_id' => test()->technician->id,
        ...$overrides,
    ];
}

function createWorkOrder(array $overrides = []): WorkOrder
{
    test()->actingAs(test()->manager)->post(test()->url.'/work-orders', workOrderInput($overrides))->assertSessionHasNoErrors()->assertRedirect();

    return WorkOrder::query()->latest('created_at')->latest('number')->firstOrFail();
}

function pdfUpload(): UploadedFile
{
    return UploadedFile::fake()->createWithContent('rapport.pdf', "%PDF-1.4\n%%EOF\n");
}

describe('managing work orders', function () {
    it('lets a manager create and assign a work order, logged and audited', function () {
        $workOrder = createWorkOrder();

        expect($workOrder->organization_id)->toBe($this->company->id)
            ->and($workOrder->reference())->toBe('WO-00001')
            ->and($workOrder->status->value)->toBe('new')
            ->and($workOrder->priority->value)->toBe('high')
            ->and($workOrder->assigned_to_user_id)->toBe($this->technician->id)
            ->and(WorkOrderLog::query()->pluck('type')->map->value->all())->toEqualCanonicalizing(['created', 'assigned']);

        $audit = AuditLog::query()->where('event', AuditEvent::WORK_ORDER_CREATED)->sole();
        expect(json_encode($audit->metadata))->not->toContain('Storing')->not->toContain('E12');
    });

    it('numbers work orders per organization', function () {
        createWorkOrder();
        $second = createWorkOrder(['title' => 'Tweede']);

        $other = Organization::factory()->create();
        shareWith($this->property, $other, AccessPermission::Edit);
        $otherManager = memberOf($other, OrganizationRole::Owner);
        $this->actingAs($otherManager)->post("{$this->url}/work-orders", workOrderInput(['assigned_to_user_id' => '']))->assertRedirect();

        expect($second->reference())->toBe('WO-00002')
            ->and(WorkOrder::query()->where('organization_id', $other->id)->sole()->number)->toBe(1);
    });

    it('marks a work order with a date as scheduled, and back to new without one', function () {
        $workOrder = createWorkOrder(['scheduled_on' => '2026-12-20']);
        expect($workOrder->status->value)->toBe('scheduled');

        $this->actingAs($this->manager)->put("/work-orders/{$workOrder->id}", workOrderInput(['scheduled_on' => '']))->assertRedirect();

        expect($workOrder->fresh()->status->value)->toBe('new')
            ->and(WorkOrderLog::query()->where('type', 'updated')->sole()->changes)->toContain('scheduled_on', 'status');
    });

    it('validates the work order', function (array $input, string $field) {
        $this->actingAs($this->manager)->post("{$this->url}/work-orders", workOrderInput($input))->assertSessionHasErrors($field);

        expect(WorkOrder::query()->count())->toBe(0);
    })->with([
        'no title' => [['title' => ''], 'title'],
        'unknown priority' => [['priority' => 'asap'], 'priority'],
        'bad date' => [['scheduled_on' => '20-12-2026'], 'scheduled_on'],
        'far future' => [['scheduled_on' => '2040-01-01'], 'scheduled_on'],
    ]);

    it('only links installations of the same property that are in use', function () {
        [$otherProperty] = propertyWithOwner();
        $foreign = Asset::factory()->for($otherProperty)->create();
        $archived = Asset::factory()->for($this->property)->archived()->create();

        $this->actingAs($this->manager)->post("{$this->url}/work-orders", workOrderInput(['asset_id' => $foreign->id]))->assertSessionHasErrors('asset_id');
        $this->actingAs($this->manager)->post("{$this->url}/work-orders", workOrderInput(['asset_id' => $archived->id]))->assertSessionHasErrors('asset_id');
    });

    it('only assigns active members of the own organization', function () {
        $outsider = memberOf(Organization::factory()->create(), OrganizationRole::Technician);
        $removed = memberOf($this->company, OrganizationRole::Technician);
        $removed->memberships()->update(['status' => 'removed']);

        $this->actingAs($this->manager)->post("{$this->url}/work-orders", workOrderInput(['assigned_to_user_id' => $outsider->id]))->assertSessionHasErrors('assigned_to_user_id');
        $this->actingAs($this->manager)->post("{$this->url}/work-orders", workOrderInput(['assigned_to_user_id' => $removed->id]))->assertSessionHasErrors('assigned_to_user_id');

        $workOrder = createWorkOrder();
        $this->actingAs($this->manager)->post("/work-orders/{$workOrder->id}/assign", ['assigned_to_user_id' => $outsider->id])->assertSessionHasErrors('assigned_to_user_id');
        expect($workOrder->fresh()->assigned_to_user_id)->toBe($this->technician->id);
    });

    it('reassigns: the previous technician loses access at once, the history stays', function () {
        $workOrder = createWorkOrder();

        $this->actingAs($this->manager)->post("/work-orders/{$workOrder->id}/assign", ['assigned_to_user_id' => $this->colleague->id])->assertRedirect();

        $this->actingAs($this->technician)->get("/work-orders/{$workOrder->id}")->assertNotFound();
        $this->actingAs($this->colleague)->get("/work-orders/{$workOrder->id}")->assertOk();
        expect(WorkOrderLog::query()->where('type', 'assigned')->count())->toBe(2)
            ->and(AuditLog::query()->where('event', AuditEvent::WORK_ORDER_ASSIGNED)->sole()->metadata)
            ->toMatchArray(['from_user_id' => $this->technician->id, 'to_user_id' => $this->colleague->id]);
    });

    it('cancels a work order, which then is read only', function () {
        $workOrder = createWorkOrder();

        $this->actingAs($this->manager)->post("/work-orders/{$workOrder->id}/cancel")->assertRedirect();

        expect($workOrder->fresh()->status->value)->toBe('cancelled');
        $this->actingAs($this->manager)->put("/work-orders/{$workOrder->id}", workOrderInput())->assertForbidden();
        $this->actingAs($this->technician)->post("/work-orders/{$workOrder->id}/start")->assertForbidden();
        $this->actingAs($this->technician)->post("/work-orders/{$workOrder->id}/complete")->assertForbidden();
        Notification::assertNothingSent();
    });

    it('lists all work orders for managers and viewers, only assigned ones for technicians', function () {
        createWorkOrder();
        createWorkOrder(['title' => 'Ander werk', 'assigned_to_user_id' => $this->colleague->id]);
        $viewer = memberOf($this->company, OrganizationRole::Viewer);

        $this->actingAs($this->manager)->get('/work-orders')->assertInertia(fn (Assert $page) => $page->component('WorkOrders/Index')->has('workOrders.data', 2)->where('seesAll', true));
        $this->actingAs($viewer)->get('/work-orders')->assertInertia(fn (Assert $page) => $page->has('workOrders.data', 2));
        $this->actingAs($this->technician)->get('/work-orders')->assertInertia(fn (Assert $page) => $page
            ->has('workOrders.data', 1)
            ->where('workOrders.data.0.title', 'Storing warmtepomp')
            ->where('seesAll', false));
    });

    it('shows work orders on the property and installation pages', function () {
        createWorkOrder();

        $this->actingAs($this->manager)->get($this->url)->assertInertia(fn (Assert $page) => $page->has('workOrders', 1)->where('can.createWorkOrder', true));
        $this->actingAs($this->owner)->get($this->url)->assertInertia(fn (Assert $page) => $page->has('workOrders', 1)->where('can.createWorkOrder', false));
        $this->actingAs($this->owner)->get("{$this->url}/assets/{$this->asset->id}")->assertInertia(fn (Assert $page) => $page->has('workOrders', 1));
        $this->actingAs($this->owner)->get("{$this->url}/assets/{$this->otherAsset->id}")->assertInertia(fn (Assert $page) => $page->has('workOrders', 0));
    });
});

describe('technician', function () {
    it('sees the assigned work order with its installation, not the property', function () {
        $workOrder = createWorkOrder();

        $this->actingAs($this->technician)->get("/work-orders/{$workOrder->id}")->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('WorkOrders/Show')
            ->where('mode', 'company')
            ->where('property.address', $this->property->addressLine())
            ->where('property.canOpen', false)
            ->where('asset.name', 'Warmtepomp')
            ->where('asset.serialNumber', 'SN-TEST-1')
            ->where('asset.canOpen', false)
            ->where('can.start', true)
            ->where('can.complete', true)
            ->where('can.update', false)
            ->where('can.cancel', false));

        $this->actingAs($this->technician)->get($this->url)->assertNotFound();
        $this->actingAs($this->technician)->get("{$this->url}/assets/{$this->asset->id}")->assertNotFound();
        $this->actingAs($this->technician)->get("{$this->url}/assets/{$this->otherAsset->id}")->assertNotFound();
        $this->actingAs($this->technician)->get("{$this->url}/documents/create")->assertNotFound();
    });

    it('does not see work that is not assigned to them', function () {
        $workOrder = createWorkOrder(['assigned_to_user_id' => $this->colleague->id]);

        $this->actingAs($this->technician)->get("/work-orders/{$workOrder->id}")->assertNotFound();
        $this->actingAs($this->technician)->post("/work-orders/{$workOrder->id}/start")->assertNotFound();
        $this->actingAs($this->technician)->post("/work-orders/{$workOrder->id}/notes", ['body' => 'x'])->assertNotFound();
    });

    it('starts, adds notes and photos, and completes; the owners get an e-mail', function () {
        $coOwner = User::factory()->create();
        PropertyOwnership::factory()->for($this->property)->for($coOwner)->create();
        $resident = User::factory()->create();
        PropertyMembership::factory()->for($this->property)->for($resident)->create();
        $workOrder = createWorkOrder();
        $base = "/work-orders/{$workOrder->id}";

        $this->actingAs($this->technician)->post("{$base}/start")->assertRedirect();
        $this->actingAs($this->technician)->post("{$base}/notes", ['body' => 'Code van de garagepoort: 1234'])->assertRedirect();
        $this->actingAs($this->technician)->post("{$base}/documents", ['file' => pdfUpload(), 'title' => ''])->assertSessionHasNoErrors();
        $this->actingAs($this->technician)->post("{$base}/complete", ['report' => 'Sensor vervangen, toestel werkt.'])->assertRedirect();

        $workOrder->refresh();
        $document = Document::query()->sole();
        expect($workOrder->status->value)->toBe('completed')
            ->and($workOrder->started_at)->not->toBeNull()
            ->and($workOrder->completed_by_user_id)->toBe($this->technician->id)
            ->and($workOrder->report)->toBe('Sensor vervangen, toestel werkt.')
            ->and($document->work_order_id)->toBe($workOrder->id)
            ->and($document->asset_id)->toBe($this->asset->id)
            ->and($document->title)->toBe('rapport')
            ->and($document->uploaded_by_organization_id)->toBe($this->company->id);

        Notification::assertSentTo([$this->owner, $coOwner], WorkOrderCompletedNotification::class);
        Notification::assertNotSentTo([$resident, $this->technician], WorkOrderCompletedNotification::class);

        $mail = (new WorkOrderCompletedNotification($workOrder))->toMail($this->owner);
        $text = implode(' ', $mail->introLines);
        expect($mail->subject)->toBe('Werkorder uitgevoerd: Storing warmtepomp')
            ->and($text)->toContain('Testinstallaties')->not->toContain($this->property->street)->not->toContain('1234')
            ->and($mail->actionUrl)->toEndWith($base);

        foreach (AuditLog::query()->where('event', 'like', 'work_order.%')->get() as $log) {
            expect(json_encode($log->metadata))->not->toContain('1234')->not->toContain('Sensor');
        }
    });

    it('can download the photos of the work order, but no other documents of the property', function () {
        $workOrder = createWorkOrder();
        $this->actingAs($this->technician)->post("/work-orders/{$workOrder->id}/documents", ['file' => pdfUpload(), 'title' => 'Foto'])->assertSessionHasNoErrors();
        $photo = Document::query()->sole();
        $other = Document::factory()->for($this->property)->create();

        $this->actingAs($this->technician)->get("{$this->url}/documents/{$photo->id}/download")->assertOk();
        $this->actingAs($this->technician)->get("{$this->url}/documents/{$other->id}/download")->assertNotFound();
        $this->actingAs($this->technician)->get("/work-orders/{$workOrder->id}")->assertInertia(fn (Assert $page) => $page->has('documents', 1));

        // After reassignment, the photo is gone too.
        $this->actingAs($this->manager)->post("/work-orders/{$workOrder->id}/assign", ['assigned_to_user_id' => '']);
        $this->actingAs($this->technician)->get("{$this->url}/documents/{$photo->id}/download")->assertNotFound();
    });

    it('rejects files that are not what they claim to be', function () {
        $workOrder = createWorkOrder();
        $fake = UploadedFile::fake()->createWithContent('foto.jpg', 'geen afbeelding');

        $this->actingAs($this->technician)->post("/work-orders/{$workOrder->id}/documents", ['file' => $fake])->assertSessionHasErrors('file');

        expect(Document::query()->count())->toBe(0);
    });

    it('cannot work with only a view grant', function () {
        $workOrder = createWorkOrder();
        $this->grant->forceFill(['permission' => AccessPermission::View])->save();

        $this->actingAs($this->technician)->get("/work-orders/{$workOrder->id}")->assertOk()->assertInertia(fn (Assert $page) => $page->where('can.complete', false));
        $this->actingAs($this->technician)->post("/work-orders/{$workOrder->id}/complete")->assertForbidden();
        $this->actingAs($this->manager)->post("{$this->url}/work-orders", workOrderInput())->assertForbidden();
    });

    it('completing twice has no effect the second time', function () {
        $workOrder = createWorkOrder();

        $this->actingAs($this->technician)->post("/work-orders/{$workOrder->id}/complete")->assertRedirect();
        $this->actingAs($this->technician)->post("/work-orders/{$workOrder->id}/complete")->assertForbidden();

        expect(WorkOrderLog::query()->where('type', 'status')->count())->toBe(1);
        Notification::assertSentToTimes($this->owner, WorkOrderCompletedNotification::class, 1);
    });
});

describe('household', function () {
    it('lets owners and members read the work order, without internal log or technician', function (string $who) {
        $workOrder = createWorkOrder();
        $this->actingAs($this->technician)->post("/work-orders/{$workOrder->id}/notes", ['body' => 'Intern']);
        $user = $who === 'owner' ? $this->owner : tap(User::factory()->create(), fn (User $u) => PropertyMembership::factory()->for($this->property)->for($u)->create());

        $this->actingAs($user)->get("/work-orders/{$workOrder->id}")->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('mode', 'household')
            ->where('logs', [])
            ->where('workOrder.assignee', null)
            ->where('workOrder.organizationName', 'Testinstallaties')
            ->where('property.address', null)
            ->where('asset.serialNumber', null)
            ->where('can.update', false)
            ->where('can.complete', false));

        $this->actingAs($user)->post("/work-orders/{$workOrder->id}/complete")->assertForbidden();
        $this->actingAs($user)->post("/work-orders/{$workOrder->id}/cancel")->assertForbidden();
        $this->actingAs($user)->post("/work-orders/{$workOrder->id}/notes", ['body' => 'x'])->assertForbidden();
        $this->actingAs($user)->post("{$this->url}/work-orders", workOrderInput())->assertForbidden();
    })->with(['owner', 'member']);
});

describe('isolation', function () {
    it('needs an edit grant: a work order alone gives no property access', function () {
        $stranger = Organization::factory()->create();
        $strangerManager = memberOf($stranger, OrganizationRole::Owner);

        $this->actingAs($strangerManager)->get("{$this->url}/work-orders/create")->assertNotFound();
        $this->actingAs($strangerManager)->post("{$this->url}/work-orders", workOrderInput(['assigned_to_user_id' => '']))->assertNotFound();

        $viewOnly = Organization::factory()->create();
        shareWith($this->property, $viewOnly, AccessPermission::View);
        $this->actingAs(memberOf($viewOnly, OrganizationRole::Owner))->post("{$this->url}/work-orders", workOrderInput(['assigned_to_user_id' => '']))->assertForbidden();
    });

    it('lets viewers and technicians not create or manage', function () {
        $workOrder = createWorkOrder();
        $viewer = memberOf($this->company, OrganizationRole::Viewer);

        $this->actingAs($viewer)->get("/work-orders/{$workOrder->id}")->assertOk();
        $this->actingAs($viewer)->post("/work-orders/{$workOrder->id}/start")->assertForbidden();
        $this->actingAs($viewer)->post("{$this->url}/work-orders", workOrderInput())->assertForbidden();
        $this->actingAs($this->technician)->post("{$this->url}/work-orders", workOrderInput())->assertNotFound();
        $this->actingAs($this->technician)->put("/work-orders/{$workOrder->id}", workOrderInput())->assertForbidden();
        $this->actingAs($this->technician)->post("/work-orders/{$workOrder->id}/assign", ['assigned_to_user_id' => $this->colleague->id])->assertForbidden();
        $this->actingAs($this->technician)->post("/work-orders/{$workOrder->id}/cancel")->assertForbidden();
    });

    it('hides work orders from other organizations, also when they share the property', function () {
        $workOrder = createWorkOrder();
        $other = Organization::factory()->create();
        shareWith($this->property, $other, AccessPermission::Edit);
        $otherManager = memberOf($other, OrganizationRole::Owner);

        $this->actingAs($otherManager)->get("/work-orders/{$workOrder->id}")->assertNotFound();
        $this->actingAs($otherManager)->post("/work-orders/{$workOrder->id}/cancel")->assertNotFound();
        $this->actingAs($otherManager)->get('/work-orders')->assertInertia(fn (Assert $page) => $page->has('workOrders.data', 0));
        $this->actingAs($otherManager)->get($this->url)->assertInertia(fn (Assert $page) => $page->has('workOrders', 0));
        $this->actingAs(User::factory()->create())->get("/work-orders/{$workOrder->id}")->assertNotFound();
    });

    it('stops the company and its technician on the next request after the grant is revoked', function () {
        $workOrder = createWorkOrder();

        $this->actingAs($this->owner)->delete("{$this->url}/access-grants/{$this->grant->id}")->assertRedirect();

        foreach ([$this->manager, $this->technician] as $user) {
            $this->actingAs($user)->get("/work-orders/{$workOrder->id}")->assertNotFound();
            $this->actingAs($user)->post("/work-orders/{$workOrder->id}/complete")->assertNotFound();
            $this->actingAs($user)->get('/work-orders')->assertInertia(fn (Assert $page) => $page->has('workOrders.data', 0));
        }
        $this->actingAs($this->owner)->get("/work-orders/{$workOrder->id}")->assertOk();
    });

    it('stops a technician who left the organization', function () {
        $workOrder = createWorkOrder();
        $this->technician->memberships()->update(['status' => 'removed']);

        $this->actingAs($this->technician)->get("/work-orders/{$workOrder->id}")->assertNotFound();
    });

    it('makes work orders read only for the company when the property is archived', function () {
        $workOrder = createWorkOrder();
        $this->actingAs($this->owner)->post("{$this->url}/archive");

        $this->actingAs($this->technician)->get("/work-orders/{$workOrder->id}")->assertNotFound();
        $this->actingAs($this->manager)->post("/work-orders/{$workOrder->id}/complete")->assertNotFound();
        $this->actingAs($this->owner)->get("/work-orders/{$workOrder->id}")->assertOk();
    });
});
