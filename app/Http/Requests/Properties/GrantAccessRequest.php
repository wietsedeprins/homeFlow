<?php

namespace App\Http\Requests\Properties;

use App\Domain\Access\Enums\AccessPermission;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * Authorization happens in the controller (PropertyPolicy::manageAccess).
 */
class GrantAccessRequest extends FormRequest
{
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
