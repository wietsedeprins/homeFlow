<?php

namespace App\Http\Requests\Assets;

use App\Domain\Assets\Enums\AssetStatus;
use App\Models\Asset;
use App\Models\AssetCategory;
use App\Models\Property;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * An installation with its category-specific fields (ADR 0008). Authorized before validation.
 */
class AssetRequest extends FormRequest
{
    private ?AssetCategory $resolvedCategory = null;

    public function authorize(): Response
    {
        $asset = $this->route('asset');

        if ($asset instanceof Asset) {
            return Gate::inspect('update', $asset);
        }

        $property = $this->route('property');

        return $property instanceof Property
            ? Gate::inspect('create', [Asset::class, $property])
            : Response::denyAsNotFound();
    }

    protected function prepareForValidation(): void
    {
        $clean = [];

        foreach (['name', 'description', 'brand', 'model', 'serial_number', 'installation_date', 'warranty_until'] as $field) {
            $value = $this->input($field);
            $clean[$field] = is_string($value) && trim($value) !== '' ? trim($value) : null;
        }

        $clean['status'] = $this->filled('status') ? $this->input('status') : AssetStatus::InUse->value;
        $clean['field_values'] = is_array($this->input('field_values')) ? $this->input('field_values') : [];

        $this->merge($clean);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'asset_category_id' => ['required', 'uuid', Rule::in($this->selectableCategoryIds())],
            'name' => ['required', 'string', 'min:2', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'brand' => ['nullable', 'string', 'max:100'],
            'model' => ['nullable', 'string', 'max:100'],
            'serial_number' => ['nullable', 'string', 'max:100'],
            'installation_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'warranty_until' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:installation_date'],
            'status' => ['required', Rule::enum(AssetStatus::class)],
            'field_values' => ['array'],
            ...($this->category()?->fieldRules() ?? []),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'asset_category_id.required' => 'Kies een categorie.',
            'asset_category_id.in' => 'Kies een categorie uit de lijst.',
            'installation_date.before_or_equal' => 'De installatiedatum kan niet in de toekomst liggen.',
            'warranty_until.after_or_equal' => 'De garantie kan niet eindigen vóór de installatiedatum.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        $names = [];
        $category = $this->category();

        foreach ($category === null ? [] : $category->fields as $field) {
            $names["field_values.{$field->field_key}"] = mb_strtolower($field->label);
        }

        return $names;
    }

    /** The chosen category, with its fields. Only valid after validation passed. */
    public function category(): ?AssetCategory
    {
        if ($this->resolvedCategory === null && in_array($this->input('asset_category_id'), $this->selectableCategoryIds(), true)) {
            $this->resolvedCategory = AssetCategory::query()->with('fields')->find($this->input('asset_category_id'));
        }

        return $this->resolvedCategory;
    }

    /**
     * @return array<string, mixed>
     */
    public function details(): array
    {
        return [
            'name' => $this->string('name')->toString(),
            'description' => $this->filled('description') ? $this->string('description')->toString() : null,
            'brand' => $this->filled('brand') ? $this->string('brand')->toString() : null,
            'model' => $this->filled('model') ? $this->string('model')->toString() : null,
            'serial_number' => $this->filled('serial_number') ? $this->string('serial_number')->toString() : null,
            'installation_date' => $this->filled('installation_date') ? $this->string('installation_date')->toString() : null,
            'warranty_until' => $this->filled('warranty_until') ? $this->string('warranty_until')->toString() : null,
            'status' => $this->string('status')->toString(),
        ];
    }

    /**
     * @return array<array-key, mixed>
     */
    public function fieldValues(): array
    {
        $values = $this->validated('field_values');

        return is_array($values) ? $values : [];
    }

    /**
     * Active categories, plus the current category of an existing installation (even if inactive).
     *
     * @return list<string>
     */
    private function selectableCategoryIds(): array
    {
        $ids = [];

        foreach (AssetCategory::query()->active()->get(['id']) as $category) {
            $ids[] = $category->id;
        }

        $asset = $this->route('asset');

        if ($asset instanceof Asset) {
            $ids[] = $asset->asset_category_id;
        }

        return array_values(array_unique($ids));
    }
}
