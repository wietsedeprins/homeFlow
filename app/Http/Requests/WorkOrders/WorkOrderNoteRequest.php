<?php

namespace App\Http\Requests\WorkOrders;

use App\Models\WorkOrder;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/** An internal note on a work order (organization only). */
class WorkOrderNoteRequest extends FormRequest
{
    public function authorize(): Response
    {
        $workOrder = $this->route('workOrder');

        return $workOrder instanceof WorkOrder ? Gate::inspect('addNote', $workOrder) : Response::denyAsNotFound();
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return ['body' => ['required', 'string', 'max:5000']];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['body.required' => 'Schrijf een notitie.'];
    }

    public function body(): string
    {
        return trim($this->string('body')->toString());
    }
}
