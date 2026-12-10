<?php

namespace App\Http\Requests\WorkOrders;

use App\Models\WorkOrder;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/** Close a work order with an optional report, which the owners and members see. */
class CompleteWorkOrderRequest extends FormRequest
{
    public function authorize(): Response
    {
        $workOrder = $this->route('workOrder');

        return $workOrder instanceof WorkOrder ? Gate::inspect('complete', $workOrder) : Response::denyAsNotFound();
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return ['report' => ['nullable', 'string', 'max:5000']];
    }

    public function report(): ?string
    {
        $report = trim($this->string('report')->toString());

        return $report === '' ? null : $report;
    }
}
