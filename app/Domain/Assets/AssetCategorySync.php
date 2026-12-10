<?php

namespace App\Domain\Assets;

use App\Domain\Assets\Enums\FieldType;
use App\Models\AssetCategory;
use App\Models\AssetCategoryField;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Brings asset_categories and asset_category_fields in line with config/asset_categories.php.
 * Idempotent: safe to run on every deploy. Categories missing from the config are deactivated
 * (assets keep them); field definitions missing from the config are removed, stored values stay.
 */
class AssetCategorySync
{
    /**
     * @return array{categories: int, fields: int}
     */
    public function sync(): array
    {
        $config = config('asset_categories');

        if (! is_array($config)) {
            throw new InvalidArgumentException('config/asset_categories.php must return an array.');
        }

        return DB::transaction(function () use ($config) {
            $fieldCount = 0;
            $order = 0;

            foreach ($config as $slug => $definition) {
                if (! is_string($slug) || ! is_array($definition) || ! is_string($definition['name'] ?? null)) {
                    throw new InvalidArgumentException("Invalid asset category definition [{$slug}].");
                }

                $category = AssetCategory::query()->where('slug', $slug)->first() ?? new AssetCategory;
                $category->slug = $slug;
                $category->name = $definition['name'];
                $category->description = is_string($definition['description'] ?? null) ? $definition['description'] : null;
                $category->sort_order = $order++;
                $category->is_active = ($definition['active'] ?? true) === true;
                $category->save();

                $fields = is_array($definition['fields'] ?? null) ? $definition['fields'] : [];
                $keys = [];
                $fieldOrder = 0;

                foreach ($fields as $key => $field) {
                    $this->syncField($category, $key, $field, $fieldOrder++);
                    $keys[] = $key;
                    $fieldCount++;
                }

                $category->fields()->whereNotIn('field_key', $keys)->delete();
            }

            AssetCategory::query()->whereNotIn('slug', array_keys($config))->update(['is_active' => false]);

            return ['categories' => count($config), 'fields' => $fieldCount];
        });
    }

    private function syncField(AssetCategory $category, mixed $key, mixed $definition, int $order): void
    {
        if (! is_string($key) || preg_match('/^[a-z][a-z0-9_]*$/', $key) !== 1 || ! is_array($definition)) {
            throw new InvalidArgumentException("Invalid field [{$category->slug}.".(is_string($key) ? $key : '?').'].');
        }

        $type = FieldType::tryFrom(is_string($definition['type'] ?? null) ? $definition['type'] : '');
        $options = $definition['options'] ?? null;

        if ($type === null || ! is_string($definition['label'] ?? null)
            || ($type === FieldType::Select && (! is_array($options) || $options === []))) {
            throw new InvalidArgumentException("Invalid field [{$category->slug}.{$key}].");
        }

        $field = $category->fields()->where('field_key', $key)->first() ?? new AssetCategoryField;
        $field->asset_category_id = $category->id;
        $field->field_key = $key;
        $field->label = $definition['label'];
        $field->field_type = $type;
        $field->unit = is_string($definition['unit'] ?? null) ? $definition['unit'] : null;
        $field->options = $type === FieldType::Select ? array_values(array_map(strval(...), array_filter($options, is_scalar(...)))) : null;
        $field->min_value = is_numeric($definition['min'] ?? null) ? (float) $definition['min'] : null;
        $field->max_value = is_numeric($definition['max'] ?? null) ? (float) $definition['max'] : null;
        $field->is_required = ($definition['required'] ?? false) === true;
        $field->sort_order = $order;
        $field->save();
    }
}
