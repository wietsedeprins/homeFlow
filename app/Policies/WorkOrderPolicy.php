<?php

namespace App\Policies;

use App\Domain\Access\PropertyAccess;
use App\Domain\WorkOrders\Enums\WorkOrderStatus;
use App\Domain\WorkOrders\WorkOrderAccess;
use App\Models\Property;
use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Auth\Access\Response;

/**
 * Work orders (ADR 0012). Who cannot see a work order gets 404; who sees it but may not do the
 * action gets 403. Closed work orders (completed, cancelled) are read only.
 */
class WorkOrderPolicy
{
    public function __construct(
        private readonly WorkOrderAccess $workOrders,
        private readonly PropertyAccess $access,
    ) {}

    public function view(User $user, WorkOrder $workOrder): Response
    {
        return $this->workOrders->canView($user, $workOrder) ? Response::allow() : Response::denyAsNotFound();
    }

    public function create(User $user, Property $property): Response
    {
        if ($this->workOrders->canCreate($user, $property)) {
            return Response::allow();
        }

        return $this->access->canView($user, $property)
            ? Response::deny('Alleen een bedrijf met bewerkrecht op deze woning maakt werkorders aan.')
            : Response::denyAsNotFound();
    }

    /** Change the details, (re)assign, schedule. */
    public function update(User $user, WorkOrder $workOrder): Response
    {
        return $this->open($user, $workOrder, $this->workOrders->canManage($user, $workOrder), 'Je mag deze werkorder niet wijzigen.');
    }

    public function cancel(User $user, WorkOrder $workOrder): Response
    {
        return $this->update($user, $workOrder);
    }

    public function start(User $user, WorkOrder $workOrder): Response
    {
        $response = $this->work($user, $workOrder);

        if ($response->allowed() && ! in_array($workOrder->status, [WorkOrderStatus::New, WorkOrderStatus::Scheduled], true)) {
            return Response::deny('Deze werkorder is al gestart.');
        }

        return $response;
    }

    public function complete(User $user, WorkOrder $workOrder): Response
    {
        return $this->work($user, $workOrder);
    }

    public function addNote(User $user, WorkOrder $workOrder): Response
    {
        return $this->work($user, $workOrder);
    }

    public function attachDocument(User $user, WorkOrder $workOrder): Response
    {
        return $this->work($user, $workOrder);
    }

    private function work(User $user, WorkOrder $workOrder): Response
    {
        return $this->open($user, $workOrder, $this->workOrders->canWork($user, $workOrder), 'Je mag niet aan deze werkorder werken.');
    }

    private function open(User $user, WorkOrder $workOrder, bool $allowed, string $message): Response
    {
        if (! $this->workOrders->canView($user, $workOrder)) {
            return Response::denyAsNotFound();
        }

        if (! $allowed) {
            return Response::deny($message);
        }

        return $workOrder->isOpen() ? Response::allow() : Response::deny('Deze werkorder is afgesloten.');
    }
}
