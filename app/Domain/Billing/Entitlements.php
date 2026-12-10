<?php

namespace App\Domain\Billing;

use App\Domain\Billing\Enums\BillingState;
use App\Domain\Billing\Enums\PlanLimit;
use App\Domain\Billing\Enums\SubscriptionStatus;
use App\Domain\Organizations\Enums\MembershipStatus;
use App\Models\Document;
use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\OrganizationMember;
use App\Models\Plan;
use App\Models\PropertyAccessGrant;
use App\Models\Subscription;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * What an organization's subscription allows (ADR 0014). Every check runs on the server and
 * reads the subscription fresh, so a webhook or an expiry counts from the next request.
 * Only organizations are limited: owners and members of a property (Home) are never blocked.
 */
class Entitlements
{
    public const READ_ONLY_MESSAGE = 'Je abonnement laat nu geen wijzigingen toe. Een eigenaar of beheerder van je organisatie kan dit regelen onder Abonnement.';

    public function subscription(Organization $organization): Subscription
    {
        $subscription = Subscription::query()->where('organization_id', $organization->id)->first();

        return $subscription ?? $this->startTrial($organization);
    }

    public function state(Organization $organization): BillingState
    {
        return $this->subscription($organization)->state();
    }

    /** Whether members may create or change anything on behalf of the organization. */
    public function allowsChanges(Organization $organization): bool
    {
        return $this->state($organization)->allowsChanges();
    }

    public function ensureAllowsChanges(Organization $organization): void
    {
        if (! $this->allowsChanges($organization)) {
            throw ValidationException::withMessages(['billing' => self::READ_ONLY_MESSAGE]);
        }
    }

    /**
     * Refuse when adding $adding would go over the plan's limit (or changes are not allowed).
     * Call it inside the transaction that adds, after locking what it counts where needed.
     */
    public function ensureWithinLimit(Organization $organization, PlanLimit $limit, int $adding = 1): void
    {
        $this->ensureAllowsChanges($organization);
        // Serializes concurrent additions for the same organization inside a transaction.
        Subscription::query()->where('organization_id', $organization->id)->lockForUpdate()->first();
        $max = $this->plan($organization)->limit($limit);

        if ($max !== null && $this->usage($organization, $limit) + $adding > $max) {
            throw ValidationException::withMessages(['billing' => $limit->exceededMessage()]);
        }
    }

    public function plan(Organization $organization): Plan
    {
        return $this->subscription($organization)->plan()->with('features')->firstOrFail();
    }

    public function usage(Organization $organization, PlanLimit $limit): int
    {
        return match ($limit) {
            PlanLimit::Members => OrganizationMember::query()
                ->where('organization_id', $organization->id)
                ->where('status', MembershipStatus::Active)
                ->count()
                + OrganizationInvitation::query()
                    ->where('organization_id', $organization->id)
                    ->open()
                    ->where('expires_at', '>', now())
                    ->count(),
            PlanLimit::Properties => PropertyAccessGrant::query()
                ->where('grantee_organization_id', $organization->id)
                ->active()
                ->whereHas('property', fn ($q) => $q->whereNull('archived_at'))
                ->distinct()
                ->count('property_id'),
            PlanLimit::StorageBytes => $this->storedBytes($organization),
        };
    }

    private function storedBytes(Organization $organization): int
    {
        $sum = Document::query()
            ->where('uploaded_by_organization_id', $organization->id)
            ->whereNull('purged_at')
            ->sum('size_bytes');

        return (int) $sum;
    }

    /**
     * The limits the organization's current usage would exceed on this plan (for a downgrade).
     *
     * @return list<PlanLimit>
     */
    public function exceededOn(Organization $organization, Plan $plan): array
    {
        $plan->loadMissing('features');

        return array_values(array_filter(
            PlanLimit::cases(),
            fn (PlanLimit $limit) => ($max = $plan->limit($limit)) !== null && $this->usage($organization, $limit) > $max,
        ));
    }

    /** A new organization starts a trial with the trial plan's limits (product decision). */
    public function startTrial(Organization $organization): Subscription
    {
        $planKey = config()->string('homeflow.billing.trial_plan');
        $plan = Plan::query()->where('key', $planKey)->first()
            ?? throw new RuntimeException("Trial plan [{$planKey}] does not exist.");

        // Race-safe: organization_id is unique, so a second insert is ignored.
        DB::table('subscriptions')->insertOrIgnore([
            'id' => (string) Str::uuid7(),
            'organization_id' => $organization->id,
            'plan_id' => $plan->id,
            'status' => SubscriptionStatus::Trialing->value,
            'trial_ends_at' => now()->addDays(config()->integer('homeflow.billing.trial_days')),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return Subscription::query()->where('organization_id', $organization->id)->firstOrFail();
    }
}
