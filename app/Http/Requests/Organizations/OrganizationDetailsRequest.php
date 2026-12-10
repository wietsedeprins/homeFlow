<?php

namespace App\Http\Requests\Organizations;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

/**
 * Shared validation for creating and updating an organization's details.
 */
abstract class OrganizationDetailsRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $vat = $this->input('vat_number');

        $this->merge([
            'name' => is_string($this->input('name')) ? trim($this->input('name')) : $this->input('name'),
            'legal_name' => is_string($this->input('legal_name')) && trim($this->input('legal_name')) !== ''
                ? trim($this->input('legal_name'))
                : null,
            // "BE 0123.456.789" -> "BE0123456789"
            'vat_number' => is_string($vat) && trim($vat) !== ''
                ? Str::upper((string) preg_replace('/[\s.\-]/', '', $vat))
                : null,
        ]);
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:255'],
            'legal_name' => ['nullable', 'string', 'max:255'],
            // Format check only: two-letter country prefix followed by 2-13 characters.
            'vat_number' => ['nullable', 'string', 'regex:/^[A-Z]{2}[0-9A-Z]{2,13}$/'],
        ];
    }

    /**
     * @return array{name: string, legal_name: string|null, vat_number: string|null}
     */
    public function details(): array
    {
        return [
            'name' => $this->string('name')->toString(),
            'legal_name' => $this->filled('legal_name') ? $this->string('legal_name')->toString() : null,
            'vat_number' => $this->filled('vat_number') ? $this->string('vat_number')->toString() : null,
        ];
    }
}
