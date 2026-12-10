<?php

namespace App\Http\Controllers\Properties;

use App\Domain\Access\Enums\AccessPermission;
use App\Domain\Access\Enums\GrantStatus;
use App\Domain\Access\PropertyAccess;
use App\Domain\Assets\Enums\AssetStatus;
use App\Domain\Customers\Enums\CustomerStatus;
use App\Domain\Documents\DocumentAccess;
use App\Domain\Organizations\Enums\OrganizationPermission;
use App\Domain\Organizations\OrganizationContext;
use App\Domain\Properties\Actions\ArchiveProperty;
use App\Domain\Properties\Actions\CreateOrganizationProperty;
use App\Domain\Properties\Actions\CreateProperty;
use App\Domain\Properties\Actions\UpdateProperty;
use App\Domain\Properties\Enums\PropertyRole;
use App\Domain\Properties\Enums\PropertyType;
use App\Domain\WorkOrders\WorkOrderAccess;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Maintenance\MaintenanceController;
use App\Http\Controllers\WorkOrders\WorkOrderController;
use App\Http\Requests\Properties\PropertyDetailsRequest;
use App\Http\Requests\Properties\StorePropertyRequest;
use App\Models\Asset;
use App\Models\Customer;
use App\Models\Document;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Property;
use App\Models\PropertyAccessGrant;
use App\Models\PropertyInvitation;
use App\Models\PropertyMembership;
use App\Models\PropertyOwnership;
use App\Models\User;
use App\Support\Address\Country;
use App\Support\Search;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PropertyController extends Controller
{
    public function __construct(
        private readonly PropertyAccess $access,
        private readonly OrganizationContext $context,
        private readonly DocumentAccess $documents,
        private readonly WorkOrderAccess $workOrders,
    ) {}

    public function index(Request $request): Response
    {
        $user = $this->user($request);
        $request->validate(['q' => ['nullable', 'string', 'max:100']]);
        $term = $request->string('q')->toString();

        // The user's own ownership/membership is eager loaded: no query per property.
        $personal = $this->access->personalProperties($user)
            ->tap(fn (Builder $query) => $this->search($query, $term))
            ->with([
                'ownerships' => fn ($query) => $query->where('user_id', $user->id)->current(),
                'memberships' => fn ($query) => $query->where('user_id', $user->id)->active(),
            ])
            ->orderBy('name')
            ->get()
            ->map(fn (Property $property) => [
                ...$this->summary($property),
                'relation' => $property->ownerships->isNotEmpty() ? 'Eigenaar' : ($property->memberships->first()?->role->label() ?? ''),
            ])
            ->values();

        $membership = $this->context->resolve($user);
        $shared = null;
        $stewardedArchive = [];

        if ($membership !== null) {
            $shared = $this->access->sharedWith($membership)
                ->tap(fn (Builder $query) => $this->search($query, $term))
                ->with(['accessGrants' => fn ($query) => $query->where('grantee_organization_id', $membership->organization_id)->active()])
                ->withExists(['ownerships as has_owner' => fn (Builder $query) => $query->whereNull('valid_until')])
                ->orderBy('name')
                ->paginate(25, pageName: 'page')
                ->withQueryString()
                ->through(function (Property $property) {
                    $grant = $property->accessGrants->first();

                    return [
                        ...$this->summary($property),
                        'permission' => $grant?->permission->label(),
                        'expiresAt' => $grant?->expires_at?->toIso8601String(),
                        'hasOwner' => (bool) $property->getAttribute('has_owner'),
                    ];
                });

            $stewardedArchive = array_values($this->access->archivedStewardedBy($membership)
                ->tap(fn (Builder $query) => $this->search($query, $term))
                ->orderBy('name')
                ->get()
                ->map(fn (Property $property) => $this->summary($property))
                ->all());
        }

        return Inertia::render('Properties/Index', [
            'personal' => $personal,
            'shared' => $shared,
            'stewardedArchive' => $stewardedArchive,
            'filters' => ['q' => $term],
            'can' => ['registerForOrganization' => $this->access->canRegisterFor($membership)],
        ]);
    }

    public function create(Request $request): Response
    {
        $membership = $this->context->resolve($this->user($request));
        $canRegister = $this->access->canRegisterFor($membership);
        $customers = [];

        if ($canRegister && $membership !== null && $membership->role->can(OrganizationPermission::ManageCustomers)) {
            $customers = array_values(Customer::query()
                ->where('organization_id', $membership->organization_id)
                ->where('status', CustomerStatus::Active)
                ->orderByRaw('lower(display_name)')
                ->limit(1000)
                ->get()
                ->map(fn (Customer $customer) => ['value' => $customer->id, 'label' => $customer->display_name])
                ->all());
        }

        $customerId = $request->query('customer');

        return Inertia::render('Properties/Create', [
            ...$this->formOptions(),
            'organization' => $canRegister ? $membership?->organization->name : null,
            'customers' => $customers,
            'preselectedCustomer' => is_string($customerId) && in_array($customerId, array_column($customers, 'value'), true) ? $customerId : null,
        ]);
    }

    public function store(StorePropertyRequest $request, CreateProperty $create, CreateOrganizationProperty $createForOrganization): RedirectResponse
    {
        $user = $this->user($request);

        if (! $request->forOrganization()) {
            $property = $create->handle($user, $request->details());

            return redirect()->route('properties.show', $property)->with('success', 'De woning is aangemaakt.');
        }

        $membership = $this->context->resolve($user);
        abort_unless($this->access->canRegisterFor($membership), 403, 'Je mag geen woningen registreren voor deze organisatie.');

        $customer = null;

        if ($request->filled('customer_id')) {
            abort_unless($membership?->role->can(OrganizationPermission::ManageCustomers) ?? false, 403);
            $customer = Customer::query()
                ->where('organization_id', $membership->organization_id)
                ->where('status', CustomerStatus::Active)
                ->find($request->string('customer_id')->toString());

            if ($customer === null) {
                throw ValidationException::withMessages(['customer_id' => 'Kies een actieve klant van je organisatie.']);
            }
        }

        /** @var OrganizationMember $membership */
        $property = $createForOrganization->handle($membership, $request->details(), $customer);

        return redirect()->route('properties.show', $property)
            ->with('success', 'De woning is geregistreerd. Nodig de eigenaar uit zodat die het dossier kan beheren.');
    }

    public function show(Request $request, Property $property): Response
    {
        Gate::authorize('view', $property);

        $user = $this->user($request);
        $isOwner = $this->access->isOwner($user, $property);
        $isMember = ! $isOwner && $this->access->isMember($user, $property);
        $grant = $isOwner || $isMember ? null : $this->access->organizationGrant($user, $property);

        $props = [
            'property' => [
                'id' => $property->id,
                'name' => $property->name,
                'street' => $property->street,
                'house_number' => $property->house_number,
                'unit' => $property->unit,
                'postal_code' => $property->postal_code,
                'city' => $property->city,
                'country_code' => $property->country_code,
                'property_type' => $property->property_type->value,
                'typeLabel' => $property->property_type->label(),
                'construction_year' => $property->construction_year,
                'living_area_m2' => $property->living_area_m2,
                'address' => $property->addressLine(),
                'isArchived' => $property->isArchived(),
                'archivedAt' => $property->archived_at?->toIso8601String(),
                'hasOwner' => $property->hasOwner(),
            ],
            'relation' => $isOwner ? 'owner' : ($isMember ? 'member' : 'organization'),
            'can' => [
                'update' => $this->access->canEdit($user, $property),
                'manageAccess' => $isOwner,
                'inviteOwner' => ! $isOwner && $this->access->canInviteOwner($user, $property),
                'archive' => $this->access->canArchive($user, $property),
                'restore' => $this->access->canRestore($user, $property),
                'createAsset' => $this->access->canEdit($user, $property),
                'createDocument' => $this->access->canEdit($user, $property),
                'createMaintenancePlan' => $this->access->canEdit($user, $property),
                'createWorkOrder' => $this->workOrders->canCreate($user, $property),
            ],
            'sharedVia' => $grant === null ? null : [
                'organizationName' => $this->context->organization()?->name,
                'permission' => $grant->permission->label(),
                'expiresAt' => $grant->expires_at?->toIso8601String(),
            ],
            // Companies see the dossier, not the people behind it (data minimisation).
            'people' => $grant !== null ? null : $this->people($user, $property, $isOwner),
        ];

        if ($isOwner) {
            $props += $this->accessManagement($property);
        } elseif ($props['can']['inviteOwner']) {
            $props['ownerInvitations'] = $this->openOwnerInvitations($property);
        }

        $membership = $grant === null ? null : $this->context->resolve($user);
        $props['customers'] = $membership !== null && $membership->role->can(OrganizationPermission::ViewCustomers)
            ? array_values($property->customers()->where('customers.organization_id', $membership->organization_id)->orderBy('display_name')->get()
                ->map(fn (Customer $customer) => ['id' => $customer->id, 'name' => $customer->display_name, 'isArchived' => $customer->isArchived()])
                ->all())
            : null;
        $props += $this->formOptions();
        $props['assets'] = array_values($property->assets()->with('category')->orderBy('archived_at', 'desc')->orderBy('name')->get()
            ->sortBy(fn (Asset $asset) => $asset->isArchived() ? 1 : 0)
            ->map(fn (Asset $asset) => [
                'id' => $asset->id,
                'name' => $asset->name,
                'categoryName' => $asset->category->name,
                'brandModel' => trim(($asset->brand ?? '').' '.($asset->model ?? '')) ?: null,
                'statusLabel' => $asset->status->label(),
                'isOutOfService' => $asset->status === AssetStatus::OutOfService,
                'warrantyUntil' => $asset->warranty_until?->toDateString(),
                'hasValidWarranty' => $asset->hasValidWarranty(),
                'isArchived' => $asset->isArchived(),
            ])
            ->all());

        $props['documents'] = array_values($this->documents->visible($user, $property)
            ->orderByRaw('archived_at is not null')
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (Document $document) => $document->toSummary())
            ->all());

        $props['maintenanceTasks'] = MaintenanceController::openTasks($property);
        $props['workOrders'] = WorkOrderController::forProperty($this->workOrders, $user, $property);

        return Inertia::render('Properties/Show', $props);
    }

    public function update(PropertyDetailsRequest $request, Property $property, UpdateProperty $update): RedirectResponse
    {
        Gate::authorize('update', $property);

        $update->handle($this->user($request), $property, $request->details());

        return back()->with('success', 'De woning is bijgewerkt.');
    }

    public function archive(Request $request, Property $property, ArchiveProperty $archive): RedirectResponse
    {
        Gate::authorize('archive', $property);
        $user = $this->user($request);

        $archive->archive($user, $property, $this->stewardOrganization($user, $property));

        return redirect()->route('properties.show', $property)->with('success', 'De woning is gearchiveerd.');
    }

    public function restore(Request $request, Property $property, ArchiveProperty $archive): RedirectResponse
    {
        Gate::authorize('restore', $property);
        $user = $this->user($request);

        $archive->restore($user, $property, $this->stewardOrganization($user, $property));

        return redirect()->route('properties.show', $property)->with('success', 'De woning is hersteld.');
    }

    /** The organization acting as steward (for the audit log), or null when an owner acts. */
    private function stewardOrganization(User $user, Property $property): ?Organization
    {
        return $this->access->isOwner($user, $property) ? null : $this->context->resolve($user)?->organization;
    }

    /**
     * @param  Builder<Property>  $query
     */
    private function search(Builder $query, ?string $term): void
    {
        $term = trim((string) $term);

        if ($term === '') {
            return;
        }

        $like = Search::containsPattern($term);

        $query->where(fn (Builder $q) => $q
            ->whereRaw('lower(properties.name) like ?', [$like])
            ->orWhereRaw('lower(properties.street) like ?', [$like])
            ->orWhereRaw('lower(properties.city) like ?', [$like])
            ->orWhereRaw('lower(properties.postal_code) like ?', [$like])
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(Property $property): array
    {
        return [
            'id' => $property->id,
            'name' => $property->name,
            'address' => $property->addressLine(),
            'typeLabel' => $property->property_type->label(),
            'isArchived' => $property->isArchived(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formOptions(): array
    {
        return [
            'typeOptions' => PropertyType::options(),
            'countryOptions' => Country::options(),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function openOwnerInvitations(Property $property): array
    {
        return array_values($property->invitations()->open()->where('role', PropertyRole::Owner)->latest()->get()
            ->map(fn (PropertyInvitation $invitation) => [
                'id' => $invitation->id,
                'email' => $invitation->email,
                'expiresAt' => $invitation->expires_at->toIso8601String(),
                'isExpired' => $invitation->isExpired(),
            ])
            ->all());
    }

    /**
     * @return array{owners: list<array<string, mixed>>, members: list<array<string, mixed>>}
     */
    private function people(User $user, Property $property, bool $isOwner): array
    {
        $owners = array_values($property->currentOwnerships()->with('user')->get()
            ->sortBy(fn (PropertyOwnership $ownership) => $ownership->user->name, SORT_NATURAL | SORT_FLAG_CASE)
            ->map(fn (PropertyOwnership $ownership) => [
                'id' => $ownership->id,
                'name' => $ownership->user->name,
                'email' => $isOwner || $ownership->user_id === $user->id ? $ownership->user->email : null,
                'isYou' => $ownership->user_id === $user->id,
            ])
            ->all());

        $members = array_values($property->memberships()->active()->with('user')->get()
            ->sortBy(fn (PropertyMembership $membership) => $membership->user->name, SORT_NATURAL | SORT_FLAG_CASE)
            ->map(fn (PropertyMembership $membership) => [
                'id' => $membership->id,
                'name' => $membership->user->name,
                'email' => $isOwner || $membership->user_id === $user->id ? $membership->user->email : null,
                'roleLabel' => $membership->role->label(),
                'isYou' => $membership->user_id === $user->id,
            ])
            ->all());

        return ['owners' => $owners, 'members' => $members];
    }

    /**
     * @return array<string, mixed>
     */
    private function accessManagement(Property $property): array
    {
        return [
            'invitations' => $property->invitations()->open()->latest()->get()
                ->map(fn (PropertyInvitation $invitation) => [
                    'id' => $invitation->id,
                    'email' => $invitation->email,
                    'roleLabel' => $invitation->role->label(),
                    'expiresAt' => $invitation->expires_at->toIso8601String(),
                    'isExpired' => $invitation->isExpired(),
                ])
                ->values()
                ->all(),
            'grants' => $property->accessGrants()->whereNull('revoked_at')->with('granteeOrganization')->latest()->get()
                ->map(fn (PropertyAccessGrant $grant) => [
                    'id' => $grant->id,
                    'organizationName' => $grant->granteeOrganization?->name,
                    'invitedEmail' => $grant->invited_email,
                    'permission' => $grant->permission->label(),
                    'expiresAt' => $grant->expires_at?->toIso8601String(),
                    'status' => $grant->status()->value,
                    'statusLabel' => $grant->status()->label(),
                    'isActive' => $grant->status() === GrantStatus::Active,
                ])
                ->values()
                ->all(),
            'roleOptions' => PropertyRole::options(),
            'permissionOptions' => AccessPermission::options(),
            'invitationExpireHours' => config()->integer('homeflow.invitations.expire_hours'),
        ];
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
