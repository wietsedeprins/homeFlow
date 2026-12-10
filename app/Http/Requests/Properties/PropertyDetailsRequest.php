<?php

namespace App\Http\Requests\Properties;

use App\Domain\Properties\Enums\PropertyType;
use App\Models\Property;
use App\Support\Address\ValidatesAddress;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Property details with country-aware address validation (Sprint 3, ADR 0007).
 * Authorization happens in the controller through PropertyPolicy, after route model binding.
 */
class PropertyDetailsRequest extends FormRequest
{
    use ValidatesAddress;

    /**
     * Updating: authorize before validating, so an outsider gets 404 instead of validation errors
     * that would confirm the property exists. Creating is authorized by StorePropertyRequest.
     */
    public function authorize(): Response
    {
        $property = $this->route('property');

        return $property instanceof Property ? Gate::inspect('update', $property) : Response::allow();
    }

    protected function prepareForValidation(): void
    {
        $this->normalizeAddress(required: true);

        $name = $this->input('name');
        $this->merge([
            'name' => is_string($name) && trim($name) !== '' ? trim($name) : null,
            'property_type' => $this->filled('property_type') ? $this->input('property_type') : PropertyType::House->value,
            'construction_year' => $this->filled('construction_year') ? $this->input('construction_year') : null,
            'living_area_m2' => $this->filled('living_area_m2') ? $this->input('living_area_m2') : null,
        ]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:255'],
            'property_type' => ['required', Rule::enum(PropertyType::class)],
            'construction_year' => ['nullable', 'integer', 'min:1000', 'max:'.(now()->year + 5)],
            'living_area_m2' => ['nullable', 'integer', 'min:1', 'max:100000'],
            ...$this->addressRules(required: true),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'house_number.regex' => 'Het huisnummer begint met een cijfer, bijvoorbeeld 12 of 12A.',
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [fn (Validator $validator) => $this->validateAddress($validator, required: true)];
    }

    /**
     * @return array{name: string, property_type: string, construction_year: ?int, living_area_m2: ?int, street: string, house_number: string, unit: ?string, postal_code: string, city: string, country_code: string}
     */
    public function details(): array
    {
        return [
            'name' => $this->string('name')->toString(),
            'property_type' => $this->string('property_type')->toString(),
            'construction_year' => $this->filled('construction_year') ? $this->integer('construction_year') : null,
            'living_area_m2' => $this->filled('living_area_m2') ? $this->integer('living_area_m2') : null,
            'street' => $this->string('street')->toString(),
            'house_number' => $this->string('house_number')->toString(),
            'unit' => $this->filled('unit') ? $this->string('unit')->toString() : null,
            'postal_code' => $this->string('postal_code')->toString(),
            'city' => $this->string('city')->toString(),
            'country_code' => $this->string('country_code')->toString(),
        ];
    }
}
