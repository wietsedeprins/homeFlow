<?php

namespace App\Http\Middleware;

use App\Domain\Billing\Entitlements;
use App\Domain\Organizations\Enums\OrganizationPermission;
use App\Domain\Organizations\Enums\OrganizationStatus;
use App\Domain\Organizations\OrganizationContext;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    public function __construct(
        private readonly OrganizationContext $context,
        private readonly Entitlements $entitlements,
    ) {}

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Data shared with every page. Only what the signed-in user may see: their own account,
     * their own memberships and the current organization. Never another user's data.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();
        $user = $user instanceof User ? $user : null;

        return [
            ...parent::share($request),
            'appName' => config('app.name'),
            'auth' => [
                'user' => $user === null ? null : [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'emailVerified' => $user->hasVerifiedEmail(),
                ],
            ],
            // Always queried fresh (never a relation cached on the user) so lost memberships disappear at once.
            'organizations' => fn () => $user === null ? [] : $user->organizations()
                ->where('organizations.status', OrganizationStatus::Active)
                ->get()
                ->map(fn (Organization $organization) => [
                    'id' => $organization->id,
                    'name' => $organization->name,
                ])->values()->all(),
            'currentOrganization' => function () use ($user) {
                $membership = $this->context->resolve($user);

                if ($membership === null) {
                    return null;
                }

                $subscription = $this->entitlements->subscription($membership->organization);
                $state = $subscription->state();

                return [
                    'id' => $membership->organization->id,
                    'name' => $membership->organization->name,
                    'role' => $membership->role->value,
                    'roleLabel' => $membership->role->label(),
                    'can' => [
                        'update' => $membership->role->canUpdateOrganization(),
                        'manageMembers' => $membership->role->canManageMembers(),
                        'viewCustomers' => $membership->role->can(OrganizationPermission::ViewCustomers),
                        // Every member sees the menu item: technicians get their own assigned work.
                        'viewAllWorkOrders' => $membership->role->can(OrganizationPermission::ViewWorkOrders),
                        'manageBilling' => $membership->role->can(OrganizationPermission::ManageBilling),
                    ],
                    // For the banner (ADR 0014). The server enforces read-only on every request.
                    'billing' => [
                        'state' => $state->value,
                        'stateLabel' => $state->label(),
                        'readOnly' => ! $state->allowsChanges(),
                        'usableUntil' => $subscription->usableUntil()?->toIso8601String(),
                    ],
                ];
            },
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
                // Fortify status messages, e.g. "verification-link-sent", "profile-information-updated".
                'status' => fn () => $request->session()->get('status'),
            ],
        ];
    }
}
