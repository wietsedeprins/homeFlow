<?php

namespace App\Http\Controllers\Properties;

use App\Domain\Access\Actions\AcceptAccessGrant;
use App\Domain\Access\PropertyAccess;
use App\Domain\Organizations\OrganizationContext;
use App\Http\Controllers\Controller;
use App\Http\Requests\Properties\AcceptAccessGrantRequest;
use App\Models\Organization;
use App\Models\PropertyAccessGrant;
use App\Models\User;
use App\Support\MasksEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AcceptAccessGrantController extends Controller
{
    public function __construct(private readonly PropertyAccess $access) {}

    /**
     * Public page behind the link a company contact receives. Shows the property name and the
     * offered permission only for a valid, open invitation, never the address.
     */
    public function show(Request $request, string $token): Response
    {
        $grant = PropertyAccessGrant::query()
            ->where('token_hash', PropertyAccessGrant::hashToken($token))
            ->with(['property', 'grantedBy'])
            ->first();

        if ($grant === null || ! $grant->isPendingInvitation()) {
            return Inertia::render('Properties/AccessInvitation', ['state' => 'invalid', 'token' => $token]);
        }

        $user = $request->user();
        $organizations = $user instanceof User ? $this->acceptableOrganizations($user) : [];

        $state = match (true) {
            ! $user instanceof User => 'guest',
            Str::lower($user->email) !== Str::lower($grant->invited_email) => 'wrong_account',
            ! $user->hasVerifiedEmail() => 'unverified',
            $organizations === [] => 'no_organization',
            default => 'ready',
        };

        if (in_array($state, ['guest', 'unverified'], true)) {
            $request->session()->put('url.intended', $request->fullUrl());
        }

        return Inertia::render('Properties/AccessInvitation', [
            'state' => $state,
            'token' => $token,
            'invitation' => [
                'propertyName' => $grant->property->name,
                'ownerName' => $grant->grantedBy?->name,
                'permission' => $grant->permission->label(),
                'expiresAt' => $grant->expires_at?->toIso8601String(),
                'invitationExpiresAt' => $grant->invitation_expires_at->toIso8601String(),
                'email' => MasksEmail::mask($grant->invited_email),
            ],
            'organizations' => $state === 'ready' ? $organizations : [],
        ]);
    }

    public function store(AcceptAccessGrantRequest $request, string $token, AcceptAccessGrant $accept, OrganizationContext $context): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $organization = Organization::query()->find($request->string('organization_id')->toString());

        if ($organization === null || ! $this->access->canAcceptFor($user, $organization)) {
            throw ValidationException::withMessages(['organization_id' => 'Alleen een eigenaar of beheerder van de organisatie kan dit aanvaarden.']);
        }

        $grant = $accept->handle($user, $token, $organization);
        $context->switchTo($user, $organization);

        return redirect()->route('properties.show', $grant->property_id)
            ->with('success', "{$organization->name} heeft nu toegang tot {$grant->property->name}.");
    }

    /**
     * @return list<array{id: string, name: string}>
     */
    private function acceptableOrganizations(User $user): array
    {
        return array_values($user->organizations()->where('organizations.status', 'active')->get()
            ->filter(fn (Organization $organization) => $this->access->canAcceptFor($user, $organization))
            ->map(fn (Organization $organization) => ['id' => $organization->id, 'name' => $organization->name])
            ->all());
    }
}
