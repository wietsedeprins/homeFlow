<?php

namespace App\Http\Requests\Maintenance;

use App\Domain\Maintenance\Enums\IntervalUnit;
use App\Models\MaintenancePlan;
use App\Models\Property;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * A maintenance plan: title, frequency chosen by the user and the (next) due date. Authorized
 * before validation.
 */
class MaintenancePlanRequest extends FormRequest
{
    public function authorize(): Response
    {
        $plan = $this->route('maintenancePlan');

        if ($plan instanceof MaintenancePlan) {
            return Gate::inspect('update', $plan);
        }

        $property = $this->route('property');

        return $property instanceof Property
            ? Gate::inspect('create', [MaintenancePlan::class, $property])
            : Response::denyAsNotFound();
    }

    protected function prepareForValidation(): void
    {
        $clean = [];

        foreach (['title', 'description', 'asset_id', 'interval_unit', 'interval_value', 'due_on'] as $field) {
            $value = $this->input($field);
            $clean[$field] = is_string($value) && trim($value) !== '' ? trim($value) : (is_int($value) ? $value : null);
        }

        // "Once" has no interval at all.
        if ($clean['interval_unit'] === null) {
            $clean['interval_value'] = null;
        }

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
            'interval_unit' => ['nullable', Rule::enum(IntervalUnit::class)],
            'interval_value' => ['nullable', 'required_with:interval_unit', 'integer', 'min:1', 'max:120'],
            // A past date is allowed: maintenance that is already late shows up as overdue.
            'due_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:'.today()->addYears(20)->toDateString()],
            'asset_id' => ['nullable', 'uuid', Rule::exists('assets', 'id')->where(fn (Builder $query) => $this->linkableAssets($query))],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'title.required' => 'Geef het onderhoud een naam.',
            'interval_value.required_with' => 'Geef aan om de hoeveel maanden of jaren.',
            'due_on.required' => 'Kies de datum van het (volgende) onderhoud.',
            'asset_id.exists' => 'Kies een installatie van deze woning.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function details(): array
    {
        $unit = $this->filled('interval_unit') ? $this->string('interval_unit')->toString() : null;

        return [
            'title' => $this->string('title')->toString(),
            'description' => $this->filled('description') ? $this->string('description')->toString() : null,
            'interval_unit' => $unit,
            'interval_value' => $unit === null ? null : $this->integer('interval_value'),
        ];
    }

    public function assetId(): ?string
    {
        return $this->filled('asset_id') ? $this->string('asset_id')->toString() : null;
    }

    public function dueOn(): Carbon
    {
        return Carbon::createFromFormat('Y-m-d', $this->string('due_on')->toString())?->startOfDay() ?? today();
    }

    /** Installations of this property that are in use; an existing link may stay. */
    private function linkableAssets(Builder $query): void
    {
        $property = $this->route('property');
        $plan = $this->route('maintenancePlan');
        $current = $plan instanceof MaintenancePlan ? $plan->asset_id : null;

        $query->where('property_id', $property instanceof Property ? $property->id : null)
            ->where(fn (Builder $q) => $q->whereNull('archived_at')->when($current !== null, fn (Builder $c) => $c->orWhere('id', $current)));
    }
}
