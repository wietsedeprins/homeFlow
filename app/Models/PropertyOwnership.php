<?php

namespace App\Models;

use Database\Factories\PropertyOwnershipFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Nothing is mass assignable: ownerships change only through the Properties domain actions.
 *
 * @property string $id
 * @property string $property_id
 * @property string $user_id
 * @property Carbon $valid_from
 * @property Carbon|null $valid_until
 * @property string|null $ended_by_user_id
 * @property-read Property $property
 * @property-read User $user
 */
class PropertyOwnership extends Model
{
    /** @use HasFactory<PropertyOwnershipFactory> */
    use HasFactory, HasUuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'valid_from' => 'datetime',
            'valid_until' => 'datetime',
        ];
    }

    public function isCurrent(): bool
    {
        return $this->valid_until === null;
    }

    /** @param  Builder<self>  $query */
    public function scopeCurrent(Builder $query): void
    {
        $query->whereNull('valid_until');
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
