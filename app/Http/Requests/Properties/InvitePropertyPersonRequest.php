<?php

namespace App\Http\Requests\Properties;

use App\Domain\Properties\Enums\PropertyRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Authorization happens in the controller (PropertyPolicy::manageAccess), after route model
 * binding, so a property without access yields 404.
 */
class InvitePropertyPersonRequest extends FormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email', 'max:255'],
            'role' => ['required', Rule::enum(PropertyRole::class)],
        ];
    }

    public function role(): PropertyRole
    {
        return PropertyRole::from($this->string('role')->toString());
    }
}
