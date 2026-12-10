<?php

namespace App\Http\Requests\Properties;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

/**
 * Minimal address validation (Sprint 2). Structured address checks follow in Sprint 3.
 * Authorization for updates happens in the controller through PropertyPolicy.
 */
class PropertyDetailsRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $trimmed = [];

        foreach (['name', 'street', 'house_number', 'unit', 'postal_code', 'city', 'country_code'] as $field) {
            $value = $this->input($field);
            $trimmed[$field] = is_string($value) && trim($value) !== '' ? trim($value) : null;
        }

        $trimmed['country_code'] = Str::upper($trimmed['country_code'] ?? 'BE');

        $this->merge($trimmed);
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:255'],
            'street' => ['required', 'string', 'max:255'],
            'house_number' => ['required', 'string', 'max:20'],
            'unit' => ['nullable', 'string', 'max:20'],
            'postal_code' => ['required', 'string', 'max:20'],
            'city' => ['required', 'string', 'max:255'],
            'country_code' => ['required', 'string', 'size:2', 'alpha'],
        ];
    }

    /**
     * @return array{name: string, street: string, house_number: string, unit: ?string, postal_code: string, city: string, country_code: string}
     */
    public function details(): array
    {
        return [
            'name' => $this->string('name')->toString(),
            'street' => $this->string('street')->toString(),
            'house_number' => $this->string('house_number')->toString(),
            'unit' => $this->filled('unit') ? $this->string('unit')->toString() : null,
            'postal_code' => $this->string('postal_code')->toString(),
            'city' => $this->string('city')->toString(),
            'country_code' => $this->string('country_code')->toString(),
        ];
    }
}
