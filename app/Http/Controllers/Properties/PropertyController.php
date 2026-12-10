<?php

namespace App\Http\Controllers\Properties;

use App\Domain\Access\Enums\AccessPermission;
use App\Domain\Access\Enums\GrantStatus;
use App\Domain\Access\PropertyAccess;
use App\Domain\Organizations\OrganizationContext;
use App\Domain\Properties\Actions\CreateProperty;
use App\Domain\Properties\Actions\UpdateProperty;
use App\Domain\Properties\Enums\PropertyRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Properties\PropertyDetailsRequest;
use App\Models\Property;
use App\Models\PropertyAccessGrant;
use App\Models\PropertyInvitation;
use App\Models\PropertyMembership;
use App\Models\PropertyOwnership;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class PropertyController extends Controller
{
    public function __construct(
        private readonly PropertyAccess $access,
        private readonly OrganizationContext $context,
    ) {}

    public function index(Request $request): Response
    {
        $user = $this->user($request);

        $personal = $this->access->personalProperties($user)
            ->orderBy('name')
            ->get()
            ->map(fn (Property $property) => [
                'id' => $property->id,
                'name' => $property->name,
                'address' => $property->addressLine(),
                'relation' => $this->access->isOwner($user, $property) ? 'Eigenaar' : $this->memberRoleLabel($user, $property),
            ])
            ->values();

        $membership = $this->context->resolve($user);
        $shared = null;

        if ($membership !== null) {
            $shared = $this->access->sharedWith($membership)
                ->with(['accessGrants' => fn ($query) => $query->where('grantee_organization_id', $membership->organization_id)->active()])
                ->orderBy('name')
                ->get()
                ->map(function (Property $property) {
                    $grant = $property->accessGrants->first();

                    return [
                        'id' => $property->id,
                        'name' => $property->name,
                        'address' => $property->addressLine(),
                        'permission' => $grant?->permission->label(),
                        'expiresAt' => $grant?->expires_at?->toIso8601String(),
                    ];
                })
                ->values();
        }

        return Inertia::render('Properties/Index', [
            'personal' => $personal,
            'shared' => $shared,
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Properties/Create');
    }

    public function store(PropertyDetailsRequest $request, CreateProperty $create): RedirectResponse
    {
        $property = $create->handle($this->user($request), $request->details());

        return redirect()->route('properties.show', $property)->with('success', 'De woning is aangemaakt.');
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
                'address' => $property->addressLine(),
            ],
            'relation' => $isOwner ? 'owner' : ($isMember ? 'member' : 'organization'),
            'can' => [
                'update' => $this->access->canEdit($user, $property),
                'manageAccess' => $isOwner,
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
        }

        return Inertia::render('Properties/Show', $props);
    }

    public function update(PropertyDetailsRequest $request, Property $property, UpdateProperty $update): RedirectResponse
    {
        Gate::authorize('update', $property);

        $update->handle($this->user($request), $property, $request->details());

        return back()->with('success', 'De woning is bijgewerkt.');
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

    private function memberRoleLabel(User $user, Property $property): string
    {
        $membership = $property->memberships()->active()->where('user_id', $user->id)->first();

        return $membership?->role->label() ?? '';
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
