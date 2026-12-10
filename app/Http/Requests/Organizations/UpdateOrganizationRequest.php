<?php

namespace App\Http\Requests\Organizations;

use App\Domain\Organizations\OrganizationContext;

class UpdateOrganizationRequest extends OrganizationDetailsRequest
{
    public function authorize(): bool
    {
        $organization = app(OrganizationContext::class)->organization();

        return $organization !== null && ($this->user()?->can('update', $organization) ?? false);
    }
}
