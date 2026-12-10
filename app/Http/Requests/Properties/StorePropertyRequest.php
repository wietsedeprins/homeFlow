<?php

namespace App\Http\Requests\Properties;

use Illuminate\Validation\Rule;

/**
 * Creating a property: for yourself (you become the owner) or, with the right role, for the
 * current organization, optionally linked to one of its customers. The customer and the
 * organization permission are checked again in CreateOrganizationProperty.
 */
class StorePropertyRequest extends PropertyDetailsRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'register_as' => ['required', Rule::in(['owner', 'organization'])],
            'customer_id' => ['nullable', 'uuid', 'prohibited_unless:register_as,organization'],
        ];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        $this->merge([
            'register_as' => $this->filled('register_as') ? $this->input('register_as') : 'owner',
            'customer_id' => $this->filled('customer_id') ? $this->input('customer_id') : null,
        ]);
    }

    public function forOrganization(): bool
    {
        return $this->input('register_as') === 'organization';
    }
}
