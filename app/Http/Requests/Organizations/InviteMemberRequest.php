<?php

namespace App\Http\Requests\Organizations;

use App\Domain\Organizations\Enums\OrganizationRole;
use App\Domain\Organizations\OrganizationContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class InviteMemberRequest extends FormRequest
{
    public function authorize(): bool
    {
        $organization = app(OrganizationContext::class)->organization();

        return $organization !== null && ($this->user()?->can('manageMembers', $organization) ?? false);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email', 'max:255'],
            'role' => ['required', Rule::enum(OrganizationRole::class)],
        ];
    }

    public function role(): OrganizationRole
    {
        return OrganizationRole::from($this->string('role')->toString());
    }
}
