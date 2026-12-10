<?php

namespace App\Http\Controllers\WorkOrders;

use App\Domain\Documents\Actions\UploadDocument;
use App\Domain\Documents\DocumentAccess;
use App\Domain\Organizations\Enums\MembershipStatus;
use App\Domain\Organizations\Enums\OrganizationPermission;
use App\Domain\Organizations\OrganizationContext;
use App\Domain\WorkOrders\Actions\ManageWorkOrder;
use App\Domain\WorkOrders\Enums\WorkOrderLogType;
use App\Domain\WorkOrders\Enums\WorkOrderPriority;
use App\Domain\WorkOrders\Enums\WorkOrderStatus;
use App\Domain\WorkOrders\WorkOrderAccess;
use App\Http\Controllers\Controller;
use App\Http\Requests\WorkOrders\AssignWorkOrderRequest;
use App\Http\Requests\WorkOrders\CompleteWorkOrderRequest;
use App\Http\Requests\WorkOrders\WorkOrderDocumentRequest;
use App\Http\Requests\WorkOrders\WorkOrderNoteRequest;
use App\Http\Requests\WorkOrders\WorkOrderRequest;
use App\Models\Asset;
use App\Models\Document;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Property;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Work orders (ADR 0012). The list and the work order pages are not nested under a property:
 * technicians see their assigned work, never the property itself. Every action is authorized by
 * WorkOrderPolicy; owners and members only read, without the internal log.
 */
class WorkOrderController extends Controller
{
    public function __construct(
        private readonly WorkOrderAccess $workOrders,
        private readonly OrganizationContext $context,
    ) {}

    /** The organization's work orders; technicians only see their own. */
    public function index(Request $request): Response
    {
        $membership = $this->membership($request);
        $filter = in_array($request->query('status'), ['open', 'closed', 'all'], true) ? $request->query('status') : 'open';
        $mine = $request->boolean('mine');

        $query = $this->workOrders->visibleFor($membership)
            ->with(['property', 'asset', 'assignee'])
            ->when($filter === 'open', fn ($q) => $q->whereIn('status', WorkOrderStatus::openValues()))
            ->when($filter === 'closed', fn ($q) => $q->whereNotIn('status', WorkOrderStatus::openValues()))
            ->when($mine, fn ($q) => $q->where('assigned_to_user_id', $membership->user_id))
            ->orderByRaw("case priority when 'urgent' then 0 when 'high' then 1 when 'normal' then 2 else 3 end")
            ->orderByRaw('scheduled_on is null')
            ->orderBy('scheduled_on')
            ->orderByDesc('number');

        $page = $query->paginate(25)->withQueryString()->through(fn (WorkOrder $workOrder) => [
            ...self::summary($workOrder),
            'propertyName' => $workOrder->property->name,
            'city' => $workOrder->property->city,
            'assetName' => $workOrder->asset?->name,
            'assigneeName' => $workOrder->assignee?->name,
        ]);

        return Inertia::render('WorkOrders/Index', [
            'workOrders' => $page,
            'filter' => $filter,
            'mine' => $mine,
            'seesAll' => $membership->role->can(OrganizationPermission::ViewWorkOrders),
        ]);
    }

    public function create(Request $request, Property $property): Response
    {
        Gate::authorize('create', [WorkOrder::class, $property]);

        $assetId = $request->query('asset');

        return Inertia::render('WorkOrders/Form', [
            'property' => ['id' => $property->id, 'name' => $property->name],
            'workOrder' => null,
            'defaultAssetId' => is_string($assetId) ? $assetId : null,
            ...$this->formOptions($property, null, $this->membership($request)->organization),
        ]);
    }

    public function store(WorkOrderRequest $request, Property $property, ManageWorkOrder $manage): RedirectResponse
    {
        $workOrder = $manage->create(
            $this->user($request),
            $this->membership($request)->organization,
            $property,
            $request->details(),
            $request->assetId(),
            $request->assigneeId(),
        );

        return redirect()->route('work-orders.show', $workOrder)->with('success', "Werkorder {$workOrder->reference()} is aangemaakt.");
    }

    public function show(Request $request, WorkOrder $workOrder, DocumentAccess $documents): Response
    {
        Gate::authorize('view', $workOrder);

        $user = $this->user($request);
        $workOrder->load(['organization', 'property', 'asset.category', 'assignee']);
        $asCompany = $this->workOrders->seesAsCompany($user, $workOrder);
        $property = $workOrder->property;
        $asset = $workOrder->asset;

        $props = [
            'mode' => $asCompany ? 'company' : 'household',
            'workOrder' => [
                ...self::summary($workOrder),
                'description' => $workOrder->description,
                'report' => $workOrder->report,
                'organizationName' => $workOrder->organization->name,
                'startedAt' => $workOrder->started_at?->toIso8601String(),
                'completedAt' => $workOrder->completed_at?->toIso8601String(),
                'cancelledAt' => $workOrder->cancelled_at?->toIso8601String(),
                'createdAt' => $workOrder->created_at->toIso8601String(),
                // Companies see who is assigned; owners and members only see the company.
                'assignee' => $asCompany && $workOrder->assignee !== null
                    ? ['id' => $workOrder->assignee->id, 'name' => $workOrder->assignee->name]
                    : null,
            ],
            'property' => [
                'id' => $property->id,
                'name' => $property->name,
                // The address is needed to do the work; owners know it already.
                'address' => $asCompany ? $property->addressLine() : null,
                'canOpen' => Gate::allows('view', $property),
            ],
            'asset' => $asset === null ? null : [
                'id' => $asset->id,
                'name' => $asset->name,
                'categoryName' => $asset->category->name,
                'brand' => $asset->brand,
                'model' => $asset->model,
                'serialNumber' => $asCompany ? $asset->serial_number : null,
                'installationDate' => $asCompany ? $asset->installation_date?->toDateString() : null,
                'warrantyUntil' => $asCompany ? $asset->warranty_until?->toDateString() : null,
                'canOpen' => Gate::allows('view', $asset),
            ],
            'documents' => array_values($workOrder->documents()->whereNull('purged_at')->whereNull('archived_at')->orderByDesc('created_at')->get()
                ->filter(fn (Document $document) => $documents->canView($user, $document))
                ->map(fn (Document $document) => $document->toSummary())
                ->all()),
            'logs' => $asCompany ? $this->logs($workOrder) : [],
            'can' => [
                'update' => Gate::allows('update', $workOrder),
                'cancel' => Gate::allows('cancel', $workOrder),
                'start' => Gate::allows('start', $workOrder),
                'complete' => Gate::allows('complete', $workOrder),
                'addNote' => Gate::allows('addNote', $workOrder),
                'attachDocument' => Gate::allows('attachDocument', $workOrder),
            ],
            'members' => Gate::allows('update', $workOrder) ? $this->members($workOrder->organization) : [],
        ];

        return Inertia::render('WorkOrders/Show', $props);
    }

    public function edit(Request $request, WorkOrder $workOrder): Response
    {
        Gate::authorize('update', $workOrder);
        $property = $workOrder->property;

        return Inertia::render('WorkOrders/Form', [
            'property' => ['id' => $property->id, 'name' => $property->name],
            'workOrder' => [
                ...self::summary($workOrder),
                'description' => $workOrder->description,
                'assetId' => $workOrder->asset_id,
            ],
            'defaultAssetId' => null,
            ...$this->formOptions($property, $workOrder, $workOrder->organization),
        ]);
    }

    public function update(WorkOrderRequest $request, WorkOrder $workOrder, ManageWorkOrder $manage): RedirectResponse
    {
        $manage->update($this->user($request), $workOrder, $request->details(), $request->assetId());

        return redirect()->route('work-orders.show', $workOrder)->with('success', 'De werkorder is bijgewerkt.');
    }

    public function assign(AssignWorkOrderRequest $request, WorkOrder $workOrder, ManageWorkOrder $manage): RedirectResponse
    {
        $assigned = $manage->assign($this->user($request), $workOrder, $request->assigneeId());

        return back()->with('success', $assigned->assigned_to_user_id === null ? 'Niemand is nog toegewezen.' : 'De werkorder is toegewezen.');
    }

    public function start(Request $request, WorkOrder $workOrder, ManageWorkOrder $manage): RedirectResponse
    {
        Gate::authorize('start', $workOrder);
        $manage->start($this->user($request), $workOrder);

        return back()->with('success', 'De werkorder is gestart.');
    }

    public function complete(CompleteWorkOrderRequest $request, WorkOrder $workOrder, ManageWorkOrder $manage): RedirectResponse
    {
        $manage->complete($this->user($request), $workOrder, $request->report());

        return back()->with('success', 'De werkorder is als uitgevoerd gemarkeerd. De eigenaars krijgen een bericht.');
    }

    public function cancel(Request $request, WorkOrder $workOrder, ManageWorkOrder $manage): RedirectResponse
    {
        Gate::authorize('cancel', $workOrder);
        $manage->cancel($this->user($request), $workOrder);

        return back()->with('success', 'De werkorder is geannuleerd.');
    }

    public function note(WorkOrderNoteRequest $request, WorkOrder $workOrder, ManageWorkOrder $manage): RedirectResponse
    {
        $manage->addNote($this->user($request), $workOrder, $request->body());

        return back()->with('success', 'De notitie is toegevoegd.');
    }

    public function document(WorkOrderDocumentRequest $request, WorkOrder $workOrder, UploadDocument $upload, ManageWorkOrder $manage): RedirectResponse
    {
        $user = $this->user($request);
        $upload->upload($user, $workOrder->property, $request->uploadedFile(), $request->details(), $workOrder->asset_id, null, $workOrder->id);
        $manage->documentAdded($user, $workOrder);

        return back()->with('success', 'Het bestand is toegevoegd.');
    }

    /**
     * Work orders on a property (or one of its installations) for the property and asset pages:
     * open ones first, at most 20.
     *
     * @return list<array<string, mixed>>
     */
    public static function forProperty(WorkOrderAccess $workOrders, User $user, Property $property, ?Asset $asset = null): array
    {
        return array_values($workOrders->onProperty($user, $property)
            ->with('organization')
            ->when($asset !== null, fn ($q) => $q->where('asset_id', $asset?->id))
            ->orderByRaw("case when status in ('new', 'scheduled', 'in_progress') then 0 else 1 end")
            ->orderByDesc('created_at')
            ->limit(20)
            ->get()
            ->map(fn (WorkOrder $workOrder) => [...self::summary($workOrder), 'organizationName' => $workOrder->organization->name])
            ->all());
    }

    /**
     * @return array<string, mixed>
     */
    private static function summary(WorkOrder $workOrder): array
    {
        return [
            'id' => $workOrder->id,
            'reference' => $workOrder->reference(),
            'title' => $workOrder->title,
            'status' => $workOrder->status->value,
            'statusLabel' => $workOrder->status->label(),
            'priority' => $workOrder->priority->value,
            'priorityLabel' => $workOrder->priority->label(),
            'scheduledOn' => $workOrder->scheduled_on?->toDateString(),
            'isOpen' => $workOrder->isOpen(),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function logs(WorkOrder $workOrder): array
    {
        return array_values($workOrder->logs()->with(['user', 'assignedUser'])->orderByDesc('created_at')->orderByDesc('id')->get()
            ->map(fn (WorkOrderLog $log) => [
                'id' => $log->id,
                'type' => $log->type->value,
                'userName' => $log->user?->name,
                'assignedUserName' => $log->assignedUser?->name,
                'fromStatus' => $log->from_status?->label(),
                'toStatus' => $log->to_status?->label(),
                'body' => $log->type === WorkOrderLogType::Note ? $log->body : null,
                'changes' => $log->changes ?? [],
                'createdAt' => $log->created_at->toIso8601String(),
            ])
            ->all());
    }

    /**
     * @return list<array{id: string, name: string, roleLabel: string}>
     */
    private function members(Organization $organization): array
    {
        return array_values($organization->members()
            ->where('status', MembershipStatus::Active)
            ->with('user')
            ->get()
            ->sortBy(fn (OrganizationMember $member) => $member->user->name)
            ->map(fn (OrganizationMember $member) => ['id' => $member->user_id, 'name' => $member->user->name, 'roleLabel' => $member->role->label()])
            ->values()
            ->all());
    }

    /**
     * @return array<string, mixed>
     */
    private function formOptions(Property $property, ?WorkOrder $workOrder, Organization $organization): array
    {
        $current = $workOrder?->asset_id;

        return [
            'assets' => array_values($property->assets()
                ->where(fn ($query) => $query->whereNull('archived_at')->when($current !== null, fn ($q) => $q->orWhere('id', $current)))
                ->orderBy('name')
                ->get()
                ->map(fn (Asset $asset) => ['value' => $asset->id, 'label' => $asset->name])
                ->all()),
            'priorities' => WorkOrderPriority::options(),
            'members' => $workOrder === null ? $this->members($organization) : [],
        ];
    }

    private function membership(Request $request): OrganizationMember
    {
        $membership = $this->context->resolve($this->user($request));
        abort_if($membership === null, 404);

        return $membership;
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
