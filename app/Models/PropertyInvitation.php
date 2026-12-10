<?php

namespace App\Models;

use App\Domain\Properties\Enums\PropertyRole;
use Database\Factories\PropertyInvitationFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Invitation for a person to become co-owner or member of a property.
 * Nothing is mass assignable.
 *
 * @property string $id
 * @property string $property_id
 * @property string $email
 * @property PropertyRole $role
 * @property string $token_hash
 * @property string|null $invited_by_user_id
 * @property Carbon $expires_at
 * @property Carbon|null $accepted_at
 * @property string|null $accepted_by_user_id
 * @property Carbon|null $revoked_at
 * @property Carbon|null $declined_at
 * @property Carbon $created_at
 * @property-read Property $property
 * @property-read User|null $invitedBy
 */
class PropertyInvitation extends Model
{
    /** @use HasFactory<PropertyInvitationFactory> */
    use HasFactory, HasUuids;

    /** @var list<string> */
    protected $hidden = ['token_hash'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'role' => PropertyRole::class,
            'expires_at' => 'datetime',
            'accepted_at' => 'datetime',
            'revoked_at' => 'datetime',
            'declined_at' => 'datetime',
        ];
    }

    public static function hashToken(string $plainToken): string
    {
        return hash('sha256', $plainToken);
    }

    public function isPending(): bool
    {
        return $this->accepted_at === null && $this->revoked_at === null && $this->expires_at->isFuture();
    }

    public function isExpired(): bool
    {
        return $this->accepted_at === null && $this->revoked_at === null && ! $this->expires_at->isFuture();
    }

    /**
     * Neither accepted nor revoked (expired ones included).
     *
     * @param  Builder<self>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->whereNull('accepted_at')->whereNull('revoked_at');
    }

    /**
     * Open, not expired invitations addressed to the user's verified e-mail address. Returns
     * nothing for an unverified account.
     *
     * @param  Builder<self>  $query
     */
    public function scopePendingFor(Builder $query, User $user): void
    {
        if (! $user->hasVerifiedEmail()) {
            $query->whereRaw('false');

            return;
        }

        $query->open()
            ->where('expires_at', '>', now())
            ->whereRaw('lower(email) = ?', [mb_strtolower($user->email)]);
    }

    /** @return BelongsTo<Property, $this> */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /** @return BelongsTo<User, $this> */
    public function invitedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by_user_id');
    }
}
