<?php

namespace App\Http\Requests\Maintenance;

use App\Models\MaintenanceTask;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;

class CompleteMaintenanceTaskRequest extends FormRequest
{
    public function authorize(): Response
    {
        $task = $this->route('maintenanceTask');

        return $task instanceof MaintenanceTask ? Gate::inspect('complete', $task) : Response::denyAsNotFound();
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'completed_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today', 'after_or_equal:2000-01-01'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'completed_on.before_or_equal' => 'De uitvoering kan niet in de toekomst liggen.',
        ];
    }

    public function completedOn(): Carbon
    {
        return Carbon::createFromFormat('Y-m-d', $this->string('completed_on')->toString())?->startOfDay() ?? today();
    }

    public function notes(): ?string
    {
        $notes = trim($this->string('notes')->toString());

        return $notes === '' ? null : $notes;
    }
}
