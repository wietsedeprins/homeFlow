<?php

namespace App\Http\Requests\Customers;

use App\Domain\Customers\Enums\CustomerType;
use App\Models\Customer;
use App\Support\Address\ValidatesAddress;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Customer details. The address is optional, but complete when given. Authorization happens in
 * the controller through CustomerPolicy.
 */
class CustomerRequest extends FormRequest
{
    use ValidatesAddress;

    /** Checked before validation, so an unauthorized request gets 403/404 and not 422. */
    public function authorize(): Response
    {
        $customer = $this->route('customer');

        return $customer instanceof Customer
            ? Gate::inspect('update', $customer)
            : Gate::inspect('create', Customer::class);
    }

    protected function prepareForValidation(): void
    {
        $this->normalizeAddress(required: false);

        $clean = [];

        foreach (['display_name', 'company_name', 'email', 'phone'] as $field) {
            $value = $this->input($field);
            $clean[$field] = is_string($value) && trim($value) !== '' ? preg_replace('/\s+/', ' ', trim($value)) : null;
        }

        $vat = $this->input('vat_number');
        $clean['vat_number'] = is_string($vat) && trim($vat) !== ''
            ? Str::upper((string) preg_replace('/[\s.\-]/', '', $vat))
            : null;
        $clean['email'] = $clean['email'] === null ? null : Str::lower((string) $clean['email']);

        if ($this->input('customer_type') !== CustomerType::Business->value) {
            $clean['company_name'] = null;
            $clean['vat_number'] = null;
        }

        $this->merge($clean);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'customer_type' => ['required', Rule::enum(CustomerType::class)],
            'display_name' => ['required', 'string', 'min:2', 'max:255'],
            'company_name' => ['nullable', 'required_if:customer_type,business', 'string', 'max:255'],
            'vat_number' => ['nullable', 'string', 'regex:/^[A-Z]{2}[0-9A-Z]{2,13}$/'],
            'email' => ['nullable', 'string', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50', 'regex:/^\+?[0-9 ()\/.\-]{6,49}$/'],
            ...$this->addressRules(required: false),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'company_name.required_if' => 'Vul de bedrijfsnaam in voor een zakelijke klant.',
            'vat_number.regex' => 'Vul een geldig btw-nummer in, bijvoorbeeld BE0123456789.',
            'phone.regex' => 'Vul een geldig telefoonnummer in.',
            'house_number.regex' => 'Het huisnummer begint met een cijfer, bijvoorbeeld 12 of 12A.',
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [fn (Validator $validator) => $this->validateAddress($validator, required: false)];
    }

    /**
     * @return array<string, string|null>
     */
    public function details(): array
    {
        $details = [];

        foreach (['customer_type', 'display_name', 'company_name', 'vat_number', 'email', 'phone', 'street', 'house_number', 'unit', 'postal_code', 'city', 'country_code'] as $field) {
            $details[$field] = $this->filled($field) ? $this->string($field)->toString() : null;
        }

        // Without an address there is no country either.
        if ($details['street'] === null) {
            $details['country_code'] = null;
            $details['unit'] = null;
        }

        return $details;
    }
}
