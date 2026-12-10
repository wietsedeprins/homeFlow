<?php

namespace App\Models;

use Database\Factories\AssetCategoryFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A platform-wide installation category (ADR 0008). Managed by AssetCategorySync from
 * config/asset_categories.php, never through user input, so nothing is mass assignable.
 *
 * @property string $id
 * @property string $slug
 * @property string $name
 * @property string|null $description
 * @property int $sort_order
 * @property bool $is_active
 * @property-read Collection<int, AssetCategoryField> $fields
 */
class AssetCategory extends Model
{
    /** @use HasFactory<AssetCategoryFactory> */
    use HasFactory, HasUuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /** @param  Builder<self>  $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /** @return HasMany<AssetCategoryField, $this> */
    public function fields(): HasMany
    {
        return $this->hasMany(AssetCategoryField::class)->orderBy('sort_order');
    }

    /**
     * Validation rules for the extra fields, keyed as "field_values.<field_key>".
     *
     * @return array<string, list<mixed>>
     */
    public function fieldRules(): array
    {
        $rules = [];

        foreach ($this->fields as $field) {
            $rules["field_values.{$field->field_key}"] = $field->rules();
        }

        return $rules;
    }

    /**
     * Keep only this category's fields and store each value in its own type. Empty values are left out.
     *
     * @param  array<array-key, mixed>  $input  Validated with fieldRules().
     * @return array<string, string|int|float|bool>
     */
    public function castFieldValues(array $input): array
    {
        $values = [];

        foreach ($this->fields as $field) {
            $value = $field->cast($input[$field->field_key] ?? null);

            if ($value !== null) {
                $values[$field->field_key] = $value;
            }
        }

        return $values;
    }

    /**
     * The category as the asset form needs it.
     *
     * @return array<string, mixed>
     */
    public function toFormDefinition(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'fields' => array_values($this->fields->map(fn (AssetCategoryField $field) => $field->toFormDefinition())->all()),
        ];
    }
}
