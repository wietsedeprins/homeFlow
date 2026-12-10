<?php

namespace App\Http\Requests\Properties;

use App\Domain\Access\Enums\AccessPermission;
use App\Models\Property;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Outsiders get 404 and users who may only view get 403 before validation runs (PropertyPolicy::manageAccess).
 */
class GrantAccessRequest extends FormRequest
{
    public function authorize(): Response
    {
        $property = $this->route('property');

        return $property instanceof Property ? Gate::inspect('manageAccess', $property) : Response::denyAsNotFound();
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email', 'max:255'],
            'permission' => ['required', Rule::enum(AccessPermission::class)],
            'expires_on' => ['nullable', 'date_format:Y-m-d', 'after:today'],
        ];
    }

    public function permission(): AccessPermission
    {
        return AccessPermission::from($this->string('permission')->toString());
    }

    /** Access ends at the end of the chosen day, Belgian time. */
    public function expiresAt(): ?Carbon
    {
        if (! $this->filled('expires_on')) {
            return null;
        }

        return Carbon::createFromFormat('Y-m-d', $this->string('expires_on')->toString(), 'Europe/Brussels')
            ?->endOfDay()
            ->utc();
    }
}
