<?php

namespace App\Models;

use App\Domain\Properties\Enums\PropertyStatus;
use App\Domain\Properties\Enums\PropertyType;
use Database\Factories\PropertyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * The central object of HomeFlow. A property belongs to no organization: who may see it is
 * decided by ownerships, memberships and access grants (App\Domain\Access\PropertyAccess).
 *
 * @property string $id
 * @property string $name
 * @property PropertyType $property_type
 * @property int|null $construction_year
 * @property int|null $living_area_m2
 * @property string $street
 * @property string $house_number
 * @property string|null $unit
 * @property string $postal_code
 * @property string $city
 * @property string $country_code
 * @property PropertyStatus $status
 * @property string|null $created_by_user_id
 * @property Carbon $created_at
 * @property Carbon|null $archived_at
 */
#[Fillable(['name', 'property_type', 'street', 'house_number', 'unit', 'postal_code', 'city', 'country_code', 'construction_year', 'living_area_m2'])]
class Property extends Model
{
    /** @use HasFactory<PropertyFactory> */
    use HasFactory, HasUuids;

    /** @var array<string, mixed> */
    protected $attributes = [
        'status' => 'active',
        'property_type' => 'house',
        'country_code' => 'BE',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => PropertyStatus::class,
            'property_type' => PropertyType::class,
            'construction_year' => 'integer',
            'living_area_m2' => 'integer',
            'archived_at' => 'datetime',
        ];
    }

    public function isArchived(): bool
    {
        return $this->status === PropertyStatus::Archived;
    }

    public function hasOwner(): bool
    {
        return $this->currentOwnerships()->exists();
    }

    public function addressLine(): string
    {
        $number = $this->unit === null ? $this->house_number : "{$this->house_number} bus {$this->unit}";

        return "{$this->street} {$number}, {$this->postal_code} {$this->city}";
    }

    /** @return HasMany<PropertyOwnership, $this> */
    public function ownerships(): HasMany
    {
        return $this->hasMany(PropertyOwnership::class);
    }

    /** @return HasMany<PropertyOwnership, $this> */
    public function currentOwnerships(): HasMany
    {
        return $this->ownerships()->whereNull('valid_until');
    }

    /** @return HasMany<PropertyMembership, $this> */
    public function memberships(): HasMany
    {
        return $this->hasMany(PropertyMembership::class);
    }

    /** @return HasMany<PropertyInvitation, $this> */
    public function invitations(): HasMany
    {
        return $this->hasMany(PropertyInvitation::class);
    }

    /** @return HasMany<Asset, $this> */
    public function assets(): HasMany
    {
        return $this->hasMany(Asset::class);
    }

    /** @return HasMany<MaintenancePlan, $this> */
    public function maintenancePlans(): HasMany
    {
        return $this->hasMany(MaintenancePlan::class);
    }

    /** @return HasMany<MaintenanceTask, $this> */
    public function maintenanceTasks(): HasMany
    {
        return $this->hasMany(MaintenanceTask::class);
    }

    /** @return HasMany<WorkOrder, $this> */
    public function workOrders(): HasMany
    {
        return $this->hasMany(WorkOrder::class);
    }

    /** @return HasMany<Document, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(Document::class);
    }

    /** @return BelongsToMany<Customer, $this> */
    public function customers(): BelongsToMany
    {
        return $this->belongsToMany(Customer::class, 'customer_properties')->withTimestamps();
    }

    /** @return HasMany<PropertyAccessGrant, $this> */
    public function accessGrants(): HasMany
    {
        return $this->hasMany(PropertyAccessGrant::class);
    }
}
