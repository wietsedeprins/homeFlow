<?php

namespace App\Models;

use App\Domain\Properties\Enums\MembershipStatus;
use App\Domain\Properties\Enums\PropertyRole;
use Database\Factories\PropertyMembershipFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Nothing is mass assignable: memberships change only through the Properties domain actions.
 *
 * @property string $id
 * @property string $property_id
 * @property string $user_id
 * @property PropertyRole $role
 * @property MembershipStatus $status
 * @property string|null $invited_by_user_id
 * @property Carbon|null $accepted_at
 * @property Carbon|null $removed_at
 * @property string|null $removed_by_user_id
 * @property-read Property $property
 * @property-read User $user
 */
class PropertyMembership extends Model
{
    /** @use HasFactory<PropertyMembershipFactory> */
    use HasFactory, HasUuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'role' => PropertyRole::class,
            'status' => MembershipStatus::class,
            'accepted_at' => 'datetime',
            'removed_at' => 'datetime',
        ];
    }

    public function isActive(): bool
    {
        return $this->status === MembershipStatus::Active;
    }

    /** @param  Builder<self>  $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('status', MembershipStatus::Active);
    }

    /** @return BelongsTo<Property, $this> */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
