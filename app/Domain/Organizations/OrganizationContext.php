<?php

namespace App\Domain\Organizations;

use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\User;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Request;

/**
 * The organization the signed-in user is currently working in.
 *
 * The chosen organization ID lives in the session, but the membership is looked up again on
 * every request, so a removed member loses access on their very next request (CLAUDE.md, rule 11).
 */
class OrganizationContext
{
    public const SESSION_KEY = 'current_organization_id';

    /** The request the cached resolution belongs to; a new request always resolves again. */
    private ?Request $resolvedFor = null;

    private ?string $resolvedUserId = null;

    private ?OrganizationMember $membership = null;

    public function __construct(private readonly Application $app) {}

    /**
     * Resolve the active membership for the user. Falls back to the user's first organization
     * when nothing (valid) is selected yet; returns null when the user has no organization.
     */
    public function resolve(?User $user): ?OrganizationMember
    {
        $request = $this->request();

        if ($this->resolvedFor === $request && $this->resolvedUserId === $user?->id) {
            return $this->membership;
        }

        $this->resolvedFor = $request;
        $this->resolvedUserId = $user?->id;

        if ($user === null) {
            return $this->membership = null;
        }

        $session = $request->session();
        $selectedId = $session->get(self::SESSION_KEY);

        if (is_string($selectedId)) {
            $membership = $user->activeMembershipIn($selectedId);

            if ($membership !== null && $membership->organization->status->value === 'active') {
                return $this->membership = $membership;
            }

            $session->forget(self::SESSION_KEY);
        }

        $first = $user->organizations()->where('organizations.status', 'active')->first();

        if ($first === null) {
            return $this->membership = null;
        }

        $session->put(self::SESSION_KEY, $first->id);

        return $this->membership = $user->activeMembershipIn($first);
    }

    public function switchTo(User $user, Organization $organization): bool
    {
        $membership = $user->activeMembershipIn($organization);

        if ($membership === null) {
            return false;
        }

        $request = $this->request();
        $request->session()->put(self::SESSION_KEY, $organization->id);
        $this->membership = $membership;
        $this->resolvedFor = $request;
        $this->resolvedUserId = $user->id;

        return true;
    }

    /** The current user's active membership in the current organization, if any. */
    public function membership(): ?OrganizationMember
    {
        $user = $this->request()->user();

        return $this->resolve($user instanceof User ? $user : null);
    }

    public function organization(): ?Organization
    {
        return $this->membership()?->organization;
    }

    /** Forget the cached resolution, e.g. after the user's memberships changed in this request. */
    public function refresh(): void
    {
        $this->resolvedFor = null;
        $this->resolvedUserId = null;
        $this->membership = null;
    }

    private function request(): Request
    {
        return $this->app->make('request');
    }
}
