<?php

namespace App\Http\Requests\Organizations;

use App\Domain\Organizations\Enums\OrganizationRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Authorization happens in the controller, after the member is confirmed to belong to the
 * current organization (so other organizations' members yield 404, not 403).
 */
class UpdateMemberRoleRequest extends FormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'role' => ['required', Rule::enum(OrganizationRole::class)],
        ];
    }

    public function role(): OrganizationRole
    {
        return OrganizationRole::from($this->string('role')->toString());
    }
}
