<?php

namespace App\Models;

use App\Domain\Identity\Enums\UserStatus;
use App\Domain\Identity\Notifications\QueuedResetPassword;
use App\Domain\Identity\Notifications\QueuedVerifyEmail;
use App\Domain\Organizations\Enums\MembershipStatus;
use App\Domain\Organizations\Enums\OrganizationRole;
use App\Domain\Organizations\Enums\OrganizationStatus;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * @property string $id
 * @property string $name
 * @property string $email
 * @property string $password
 * @property Carbon|null $email_verified_at
 * @property UserStatus $status
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasUuids, Notifiable, TwoFactorAuthenticatable;

    /** @var array<string, mixed> */
    protected $attributes = [
        'status' => 'active',
        'two_factor_secret' => null,
        'two_factor_recovery_codes' => null,
        'two_factor_confirmed_at' => null,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'status' => UserStatus::class,
            'two_factor_confirmed_at' => 'datetime',
        ];
    }

    public function sendEmailVerificationNotification(): void
    {
        $this->notify(new QueuedVerifyEmail);
    }

    /**
     * @param  string  $token
     */
    public function sendPasswordResetNotification(#[\SensitiveParameter] $token): void
    {
        $this->notify(new QueuedResetPassword($token));
    }

    public function isActive(): bool
    {
        return $this->status === UserStatus::Active;
    }

    /** Two-factor authentication is set up and confirmed with a valid code. */
    public function hasConfirmedTwoFactor(): bool
    {
        return $this->two_factor_secret !== null && $this->two_factor_confirmed_at !== null;
    }

    /**
     * Owners and admins of an active organization must use two-factor authentication
     * (ADR 0016). Queried fresh on every call, so a promotion applies on the next request.
     */
    public function requiresTwoFactor(): bool
    {
        return $this->memberships()
            ->where('status', MembershipStatus::Active)
            ->whereIn('role', array_map(
                fn (OrganizationRole $role) => $role->value,
                OrganizationRole::requiringTwoFactor(),
            ))
            ->whereHas('organization', fn (Builder $query) => $query->where('status', OrganizationStatus::Active))
            ->exists();
    }

    /** @return HasMany<OrganizationMember, $this> */
    public function memberships(): HasMany
    {
        return $this->hasMany(OrganizationMember::class);
    }

    /**
     * Organizations in which this user currently has an active membership.
     *
     * @return BelongsToMany<Organization, $this>
     */
    public function organizations(): BelongsToMany
    {
        return $this->belongsToMany(Organization::class, 'organization_members')
            ->wherePivot('status', MembershipStatus::Active->value)
            ->withPivot(['id', 'role'])
            ->orderBy('organizations.name');
    }

    /** @return HasMany<PropertyOwnership, $this> */
    public function propertyOwnerships(): HasMany
    {
        return $this->hasMany(PropertyOwnership::class);
    }

    /** @return HasMany<PropertyMembership, $this> */
    public function propertyMemberships(): HasMany
    {
        return $this->hasMany(PropertyMembership::class);
    }

    /** The active membership of this user in the given organization, if any. */
    public function activeMembershipIn(Organization|string $organization): ?OrganizationMember
    {
        $organizationId = $organization instanceof Organization ? $organization->id : $organization;

        return $this->memberships()
            ->where('organization_id', $organizationId)
            ->where('status', MembershipStatus::Active)
            ->first();
    }
}
