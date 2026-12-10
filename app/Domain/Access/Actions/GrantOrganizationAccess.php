<?php

namespace App\Domain\Access\Actions;

use App\Domain\Access\Enums\AccessPermission;
use App\Domain\Access\Enums\AccessScope;
use App\Domain\Access\Notifications\AccessGrantInvitationNotification;
use App\Domain\Access\PropertyAccess;
use App\Models\Property;
use App\Models\PropertyAccessGrant;
use App\Models\User;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class GrantOrganizationAccess
{
    public function __construct(
        private readonly PropertyAccess $access,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Share a property with a company: an invitation goes to a contact address, and access
     * starts only once an owner or admin of the company accepts it for their organization.
     */
    public function handle(User $actor, Property $property, string $email, AccessPermission $permission, ?Carbon $expiresAt): PropertyAccessGrant
    {
        if (! $this->access->canManageAccess($actor, $property)) {
            throw new AuthorizationException('Alleen een eigenaar kan toegang geven.');
        }

        if ($property->isArchived()) {
            throw ValidationException::withMessages(['email' => 'Een gearchiveerde woning kan je niet delen. Herstel de woning eerst.']);
        }

        $plainToken = Str::random(64);

        $grant = new PropertyAccessGrant;
        $grant->property_id = $property->id;
        $grant->invited_email = Str::lower(trim($email));
        $grant->token_hash = PropertyAccessGrant::hashToken($plainToken);
        $grant->invitation_expires_at = now()->addHours(config()->integer('homeflow.invitations.expire_hours'));
        $grant->granted_by_user_id = $actor->id;
        $grant->scope_type = AccessScope::Property;
        $grant->permission = $permission;
        $grant->expires_at = $expiresAt;
        $grant->save();

        $this->audit->record(AuditEvent::ACCESS_GRANT_CREATED, $actor, null, $grant, [
            'property_id' => $property->id,
            'permission' => $permission->value,
            'expires_at' => $expiresAt?->toIso8601String(),
        ]);

        Notification::route('mail', $grant->invited_email)
            ->notify(new AccessGrantInvitationNotification($grant, $plainToken));

        return $grant;
    }
}
