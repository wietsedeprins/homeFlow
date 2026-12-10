<?php

namespace App\Models;

use App\Domain\Assets\Enums\AssetStatus;
use Database\Factories\AssetFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * An installation of a property (ADR 0008). Who may see or change it is decided by the property
 * (PropertyAccess). property_id, category and field_values are set by the actions, never mass assigned.
 *
 * @property string $id
 * @property string $property_id
 * @property string $asset_category_id
 * @property string $name
 * @property string|null $description
 * @property string|null $brand
 * @property string|null $model
 * @property string|null $serial_number
 * @property Carbon|null $installation_date
 * @property Carbon|null $warranty_until
 * @property AssetStatus $status
 * @property array<string, string|int|float|bool> $field_values Values of the category's extra fields.
 * @property string|null $created_by_user_id
 * @property string|null $created_by_organization_id
 * @property Carbon $created_at
 * @property Carbon|null $archived_at
 * @property-read Property $property
 * @property-read AssetCategory $category
 */
#[Fillable(['name', 'description', 'brand', 'model', 'serial_number', 'installation_date', 'warranty_until', 'status'])]
class Asset extends Model
{
    /** @use HasFactory<AssetFactory> */
    use HasFactory, HasUuids;

    /** @var array<string, mixed> */
    protected $attributes = [
        'status' => 'in_use',
        'field_values' => '{}',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => AssetStatus::class,
            'installation_date' => 'date',
            'warranty_until' => 'date',
            'archived_at' => 'datetime',
        ];
    }

    /**
     * Stored as a JSON object, also when empty (a PHP [] would become a JSON array).
     *
     * @return Attribute<array<string, string|int|float|bool>, array<string, string|int|float|bool>>
     */
    protected function fieldValues(): Attribute
    {
        return Attribute::make(
            get: function (mixed $value): array {
                $decoded = is_string($value) ? json_decode($value, true) : null;

                return is_array($decoded) ? $decoded : [];
            },
            set: fn (array $value): string => (string) json_encode((object) $value, JSON_THROW_ON_ERROR),
        );
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    public function hasValidWarranty(): bool
    {
        return $this->warranty_until !== null && $this->warranty_until->endOfDay()->isFuture();
    }

    /** @param  Builder<self>  $query */
    public function scopeNotArchived(Builder $query): void
    {
        $query->whereNull('archived_at');
    }

    /** @return BelongsTo<Property, $this> */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /** @return HasOne<AssetQrCode, $this> */
    public function activeQrCode(): HasOne
    {
        return $this->hasOne(AssetQrCode::class)->whereNull('revoked_at');
    }

    /** @return HasMany<MaintenancePlan, $this> */
    public function maintenancePlans(): HasMany
    {
        return $this->hasMany(MaintenancePlan::class);
    }

    /** @return HasMany<Document, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(Document::class);
    }

    /** @return BelongsTo<AssetCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(AssetCategory::class, 'asset_category_id');
    }
}
