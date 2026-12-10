<?php

namespace App\Http\Requests\WorkOrders;

use App\Domain\Organizations\Enums\MembershipStatus;
use App\Models\WorkOrder;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** (Re)assign a work order to an active member of its organization, or unassign it. */
class AssignWorkOrderRequest extends FormRequest
{
    public function authorize(): Response
    {
        $workOrder = $this->route('workOrder');

        return $workOrder instanceof WorkOrder ? Gate::inspect('update', $workOrder) : Response::denyAsNotFound();
    }

    protected function prepareForValidation(): void
    {
        $value = $this->input('assigned_to_user_id');
        $this->merge(['assigned_to_user_id' => is_string($value) && trim($value) !== '' ? trim($value) : null]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $workOrder = $this->route('workOrder');

        return ['assigned_to_user_id' => self::assigneeRules($workOrder instanceof WorkOrder ? $workOrder->organization_id : null)];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['assigned_to_user_id.exists' => 'Kies een actieve medewerker van je organisatie.'];
    }

    public function assigneeId(): ?string
    {
        return $this->filled('assigned_to_user_id') ? $this->string('assigned_to_user_id')->toString() : null;
    }

    /**
     * Only active members of the given organization.
     *
     * @return array<int, mixed>
     */
    public static function assigneeRules(?string $organizationId): array
    {
        return ['nullable', 'uuid', Rule::exists('organization_members', 'user_id')
            ->where('organization_id', $organizationId)
            ->where('status', MembershipStatus::Active->value)];
    }
}
