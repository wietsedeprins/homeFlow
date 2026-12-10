<?php

namespace App\Http\Requests\Properties;

use App\Domain\Properties\Enums\PropertyRole;
use App\Models\Property;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Outsiders get 404 before validation (authorize). Whether the user may invite the chosen role
 * is checked in the controller (PropertyPolicy::manageAccess / inviteOwner).
 */
class InvitePropertyPersonRequest extends FormRequest
{
    /**
     * Outsiders get 404 before validation. Whether the user may invite this role is checked by
     * the controller once the role is validated.
     */
    public function authorize(): Response
    {
        $property = $this->route('property');

        return $property instanceof Property ? Gate::inspect('view', $property) : Response::denyAsNotFound();
    }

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
