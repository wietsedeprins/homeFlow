<?php

namespace App\Domain\Access\Actions;

use App\Domain\Access\PropertyAccess;
use App\Models\PropertyAccessGrant;
use App\Models\User;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

class RevokeAccessGrant
{
    public function __construct(
        private readonly PropertyAccess $access,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Revoke a grant, pending or active. Every access check reads the grant from the
     * database, so the organization loses access on its very next request.
     */
    public function handle(User $actor, PropertyAccessGrant $grant): void
    {
        if (! $this->access->canManageAccess($actor, $grant->property)) {
            throw new AuthorizationException('Alleen een eigenaar kan toegang intrekken.');
        }

        if ($grant->revoked_at !== null) {
            throw ValidationException::withMessages(['grant' => 'Deze toegang is al ingetrokken.']);
        }

        $grant->revoked_at = now();
        $grant->revoked_by_user_id = $actor->id;
        $grant->save();

        $this->audit->record(AuditEvent::ACCESS_GRANT_REVOKED, $actor, $grant->granteeOrganization, $grant, [
            'property_id' => $grant->property_id,
        ]);
    }
}
