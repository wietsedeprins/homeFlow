<?php

namespace App\Domain\Organizations\Actions;

use App\Domain\Billing\Entitlements;
use App\Domain\Organizations\Enums\OrganizationRole;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\User;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CreateOrganization
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly Entitlements $entitlements,
    ) {}

    /**
     * Create an organization with the given user as its first owner.
     *
     * @param  array{name: string, legal_name?: string|null, vat_number?: string|null}  $data
     */
    public function handle(User $user, array $data): Organization
    {
        return DB::transaction(function () use ($user, $data) {
            $organization = new Organization([
                'name' => $data['name'],
                'legal_name' => $data['legal_name'] ?? null,
                'vat_number' => $data['vat_number'] ?? null,
            ]);
            $organization->slug = $this->uniqueSlug($data['name']);
            $organization->created_by = $user->id;
            $organization->save();

            $membership = new OrganizationMember;
            $membership->organization_id = $organization->id;
            $membership->user_id = $user->id;
            $membership->role = OrganizationRole::Owner;
            $membership->accepted_at = now();
            $membership->save();

            $this->audit->record(AuditEvent::ORGANIZATION_CREATED, $user, $organization, $organization);

            // Every new organization starts with a trial (product decision Sprint 10).
            $this->entitlements->startTrial($organization);

            return $organization;
        });
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'organisatie';
        $slug = $base;

        while (Organization::where('slug', $slug)->exists()) {
            $slug = $base.'-'.Str::lower(Str::random(6));
        }

        return $slug;
    }
}
