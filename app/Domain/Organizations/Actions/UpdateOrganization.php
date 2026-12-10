<?php

namespace App\Domain\Organizations\Actions;

use App\Models\Organization;
use App\Models\User;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;

class UpdateOrganization
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array{name: string, legal_name?: string|null, vat_number?: string|null}  $data
     */
    public function handle(User $actor, Organization $organization, array $data): Organization
    {
        $organization->fill([
            'name' => $data['name'],
            'legal_name' => $data['legal_name'] ?? null,
            'vat_number' => $data['vat_number'] ?? null,
        ]);

        $changed = array_keys($organization->getDirty());

        if ($changed !== []) {
            $organization->save();
            // Only the names of the changed fields are logged, not their values.
            $this->audit->record(AuditEvent::ORGANIZATION_UPDATED, $actor, $organization, $organization, ['fields' => $changed]);
        }

        return $organization;
    }
}
