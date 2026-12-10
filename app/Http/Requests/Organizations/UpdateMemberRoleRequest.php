<?php

namespace App\Http\Requests\Organizations;

use App\Domain\Organizations\Enums\OrganizationRole;
use App\Domain\Organizations\OrganizationContext;
use App\Models\OrganizationMember;
use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A member of another organization yields 404 before validation runs, so validation errors never
 * confirm that the id exists. The role change itself is authorized in the controller.
 */
class UpdateMemberRoleRequest extends FormRequest
{
    public function authorize(OrganizationContext $context): Response
    {
        $member = $this->route('member');
        $user = $this->user();
        $actor = $user instanceof User ? $context->resolve($user) : null;

        return $member instanceof OrganizationMember && $actor !== null && $member->organization_id === $actor->organization_id && $member->isActive()
            ? Response::allow()
            : Response::denyAsNotFound();
    }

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
