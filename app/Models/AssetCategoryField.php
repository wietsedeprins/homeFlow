<?php

namespace App\Models;

use App\Domain\Assets\Enums\FieldType;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * An extra field of an installation category (ADR 0008). Values are stored in assets.field_values
 * under field_key. Managed by AssetCategorySync only; nothing is mass assignable.
 *
 * @property string $id
 * @property string $asset_category_id
 * @property string $field_key
 * @property string $label
 * @property FieldType $field_type
 * @property string|null $unit
 * @property list<string>|null $options
 * @property float|null $min_value
 * @property float|null $max_value
 * @property bool $is_required
 * @property int $sort_order
 */
class AssetCategoryField extends Model
{
    use HasUuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'field_type' => FieldType::class,
            'options' => 'array',
            'min_value' => 'float',
            'max_value' => 'float',
            'is_required' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /**
     * @return list<mixed>
     */
    public function rules(): array
    {
        $rules = [$this->is_required ? 'required' : 'nullable'];

        $rules = [...$rules, ...match ($this->field_type) {
            FieldType::Text => ['string', 'max:255'],
            FieldType::Integer => ['integer'],
            FieldType::Decimal => ['numeric', 'decimal:0,2'],
            FieldType::Select => ['string', Rule::in($this->options ?? [])],
            FieldType::Boolean => ['boolean'],
            FieldType::Date => ['date_format:Y-m-d'],
        }];

        if (in_array($this->field_type, [FieldType::Integer, FieldType::Decimal], true)) {
            if ($this->min_value !== null) {
                $rules[] = 'min:'.$this->min_value;
            }

            if ($this->max_value !== null) {
                $rules[] = 'max:'.$this->max_value;
            }
        }

        return $rules;
    }

    public function cast(mixed $value): string|int|float|bool|null
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (! is_scalar($value)) {
            return null;
        }

        return match ($this->field_type) {
            FieldType::Integer => (int) $value,
            FieldType::Decimal => round((float) $value, 2),
            FieldType::Boolean => filter_var($value, FILTER_VALIDATE_BOOLEAN),
            FieldType::Text, FieldType::Select, FieldType::Date => trim((string) $value),
        };
    }

    /** A stored value as text for display, e.g. "8,5 kW" or "Ja". */
    public function display(mixed $value): ?string
    {
        if ($value === null || ! is_scalar($value)) {
            return null;
        }

        $text = match ($this->field_type) {
            FieldType::Boolean => $value ? 'Ja' : 'Nee',
            FieldType::Decimal => rtrim(rtrim(number_format((float) $value, 2, ',', '.'), '0'), ','),
            FieldType::Date => Carbon::parse((string) $value)->format('d/m/Y'),
            default => (string) $value,
        };

        return $this->unit === null ? $text : "{$text} {$this->unit}";
    }

    /**
     * @return array<string, mixed>
     */
    public function toFormDefinition(): array
    {
        return [
            'key' => $this->field_key,
            'label' => $this->label,
            'type' => $this->field_type->value,
            'unit' => $this->unit,
            'options' => $this->options ?? [],
            'min' => $this->min_value,
            'max' => $this->max_value,
            'required' => $this->is_required,
        ];
    }

    /** @return BelongsTo<AssetCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(AssetCategory::class, 'asset_category_id');
    }
}
