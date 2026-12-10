<?php

namespace App\Http\Requests\Organizations;

class StoreOrganizationRequest extends OrganizationDetailsRequest
{
    /** Any signed-in, verified user may create an organization (product decision, Sprint 1). */
    public function authorize(): bool
    {
        return $this->user() !== null;
    }
}
