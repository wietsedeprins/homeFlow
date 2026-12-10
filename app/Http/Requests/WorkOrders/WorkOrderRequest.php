<?php

namespace App\Http\Requests\WorkOrders;

use App\Domain\Organizations\OrganizationContext;
use App\Domain\WorkOrders\Enums\WorkOrderPriority;
use App\Models\Property;
use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Create a work order (with an optional assignee) or change its details. Authorized before
 * validation.
 */
class WorkOrderRequest extends FormRequest
{
    public function authorize(): Response
    {
        $workOrder = $this->route('workOrder');

        if ($workOrder instanceof WorkOrder) {
            return Gate::inspect('update', $workOrder);
        }

        $property = $this->route('property');

        return $property instanceof Property
            ? Gate::inspect('create', [WorkOrder::class, $property])
            : Response::denyAsNotFound();
    }

    protected function prepareForValidation(): void
    {
        $clean = [];

        foreach (['title', 'description', 'asset_id', 'scheduled_on', 'assigned_to_user_id'] as $field) {
            $value = $this->input($field);
            $clean[$field] = is_string($value) && trim($value) !== '' ? trim($value) : null;
        }

        $clean['priority'] = $this->filled('priority') ? $this->input('priority') : WorkOrderPriority::Normal->value;

        $this->merge($clean);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'min:2', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'priority' => ['required', Rule::enum(WorkOrderPriority::class)],
            'scheduled_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:'.today()->addYears(5)->toDateString()],
            'asset_id' => ['nullable', 'uuid', Rule::exists('assets', 'id')->where(fn (Builder $query) => $this->linkableAssets($query))],
            ...($this->creating() ? ['assigned_to_user_id' => AssignWorkOrderRequest::assigneeRules($this->organizationId())] : []),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'title.required' => 'Geef de werkorder een titel.',
            'asset_id.exists' => 'Kies een installatie van deze woning.',
            'assigned_to_user_id.exists' => 'Kies een actieve medewerker van je organisatie.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function details(): array
    {
        return [
            'title' => $this->string('title')->toString(),
            'description' => $this->filled('description') ? $this->string('description')->toString() : null,
            'priority' => $this->string('priority')->toString(),
            'scheduled_on' => $this->filled('scheduled_on') ? $this->string('scheduled_on')->toString() : null,
        ];
    }

    public function assetId(): ?string
    {
        return $this->filled('asset_id') ? $this->string('asset_id')->toString() : null;
    }

    public function assigneeId(): ?string
    {
        return $this->filled('assigned_to_user_id') ? $this->string('assigned_to_user_id')->toString() : null;
    }

    private function creating(): bool
    {
        return ! $this->route('workOrder') instanceof WorkOrder;
    }

    private function organizationId(): ?string
    {
        $user = $this->user();

        return $user instanceof User ? app(OrganizationContext::class)->resolve($user)?->organization_id : null;
    }

    /** Installations of the property that are in use; an existing link may stay. */
    private function linkableAssets(Builder $query): void
    {
        $workOrder = $this->route('workOrder');
        $property = $this->route('property');
        $propertyId = $workOrder instanceof WorkOrder ? $workOrder->property_id : ($property instanceof Property ? $property->id : null);
        $current = $workOrder instanceof WorkOrder ? $workOrder->asset_id : null;

        $query->where('property_id', $propertyId)
            ->where(fn (Builder $q) => $q->whereNull('archived_at')->when($current !== null, fn (Builder $c) => $c->orWhere('id', $current)));
    }
}
