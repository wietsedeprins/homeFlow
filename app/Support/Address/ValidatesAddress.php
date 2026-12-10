<?php

namespace App\Support\Address;

use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Shared address normalization and validation for Form Requests. Fields: street, house_number,
 * unit, postal_code, city, country_code.
 */
trait ValidatesAddress
{
    /** Normalize the address fields in the request input (call from prepareForValidation). */
    protected function normalizeAddress(bool $required): void
    {
        $fields = [];

        foreach (['street', 'house_number', 'unit', 'postal_code', 'city', 'country_code'] as $field) {
            $value = $this->input($field);
            $fields[$field] = is_string($value) && trim($value) !== '' ? preg_replace('/\s+/', ' ', trim($value)) : null;
        }

        $hasAddress = $required || array_filter([$fields['street'], $fields['house_number'], $fields['postal_code'], $fields['city']]) !== [];
        $fields['country_code'] = $fields['country_code'] !== null
            ? strtoupper($fields['country_code'])
            : ($hasAddress ? Country::Belgium->value : null);

        $country = Country::tryFrom((string) $fields['country_code']);

        if ($country !== null && $fields['postal_code'] !== null) {
            $fields['postal_code'] = $country->normalizePostalCode($fields['postal_code']);
        }

        if ($fields['house_number'] !== null) {
            $fields['house_number'] = strtoupper($fields['house_number']);
        }

        $this->merge($fields);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function addressRules(bool $required): array
    {
        $presence = $required ? 'required' : 'nullable';

        return [
            'street' => [$presence, 'string', 'max:255'],
            // Starts with a number: "12", "12A", "12-14", "12 bis".
            'house_number' => [$presence, 'string', 'max:20', 'regex:/^[0-9]{1,5}[A-Z0-9\/\- ]{0,14}$/'],
            'unit' => ['nullable', 'string', 'max:20'],
            'postal_code' => [$presence, 'string', 'max:20'],
            'city' => [$presence, 'string', 'max:255'],
            'country_code' => [$presence, Rule::enum(Country::class)],
        ];
    }

    /**
     * Country-specific postal code check, and (for an optional address) all-or-nothing.
     */
    protected function validateAddress(Validator $validator, bool $required): void
    {
        $data = $validator->getData();
        $country = Country::tryFrom(is_string($data['country_code'] ?? null) ? $data['country_code'] : '');
        $postalCode = $data['postal_code'] ?? null;

        if ($country !== null && is_string($postalCode) && preg_match($country->postalCodePattern(), $postalCode) !== 1) {
            $validator->errors()->add('postal_code', "Geen geldige postcode voor {$country->label()} (bijvoorbeeld {$country->postalCodeExample()}).");
        }

        if (! $required) {
            $filled = array_filter(['street', 'house_number', 'postal_code', 'city'], fn (string $field) => ($data[$field] ?? null) !== null);

            if ($filled !== [] && count($filled) < 4) {
                $validator->errors()->add('street', 'Vul het volledige adres in (straat, nummer, postcode en gemeente) of laat het leeg.');
            }
        }
    }
}
