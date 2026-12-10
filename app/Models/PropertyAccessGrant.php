<?php

namespace App\Models;

use App\Domain\Access\Enums\AccessPermission;
use App\Domain\Access\Enums\AccessScope;
use App\Domain\Access\Enums\GrantStatus;
use Database\Factories\PropertyAccessGrantFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Explicit access for an organization to a property (ADR 0003). Nothing is mass assignable.
 *
 * @property string $id
 * @property string $property_id
 * @property string|null $grantee_organization_id
 * @property string $invited_email
 * @property string $token_hash
 * @property Carbon $invitation_expires_at
 * @property string|null $granted_by_user_id
 * @property AccessScope $scope_type
 * @property AccessPermission $permission
 * @property Carbon|null $expires_at
 * @property Carbon|null $accepted_at
 * @property string|null $accepted_by_user_id
 * @property Carbon|null $revoked_at
 * @property string|null $revoked_by_user_id
 * @property Carbon $created_at
 * @property-read Property $property
 * @property-read Organization|null $granteeOrganization
 * @property-read User|null $grantedBy
 */
class PropertyAccessGrant extends Model
{
    /** @use HasFactory<PropertyAccessGrantFactory> */
    use HasFactory, HasUuids;

    /** @var list<string> */
    protected $hidden = ['token_hash'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'scope_type' => AccessScope::class,
            'permission' => AccessPermission::class,
            'invitation_expires_at' => 'datetime',
            'expires_at' => 'datetime',
            'accepted_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public static function hashToken(string $plainToken): string
    {
        return hash('sha256', $plainToken);
    }

    public function status(): GrantStatus
    {
        return match (true) {
            $this->revoked_at !== null => GrantStatus::Revoked,
            $this->accepted_at === null && $this->invitation_expires_at->isFuture() => GrantStatus::Pending,
            $this->accepted_at === null => GrantStatus::InvitationExpired,
            $this->expires_at !== null && ! $this->expires_at->isFuture() => GrantStatus::Expired,
            default => GrantStatus::Active,
        };
    }

    public function isActive(): bool
    {
        return $this->status() === GrantStatus::Active;
    }

    public function isPendingInvitation(): bool
    {
        return $this->status() === GrantStatus::Pending;
    }

    /**
     * Grants that give access right now. Evaluated in the database on every request, so a
     * revoked or expired grant stops working at once (CLAUDE.md, rule 11).
     *
     * @param  Builder<self>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->whereNotNull('accepted_at')
            ->whereNull('revoked_at')
            ->where(fn (Builder $query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }

    /** @return BelongsTo<Property, $this> */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /** @return BelongsTo<Organization, $this> */
    public function granteeOrganization(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'grantee_organization_id');
    }

    /** @return BelongsTo<User, $this> */
    public function grantedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'granted_by_user_id');
    }
}
