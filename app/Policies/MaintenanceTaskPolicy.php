<?php

namespace App\Policies;

use App\Domain\Access\PropertyAccess;
use App\Models\MaintenanceTask;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * A task follows its property (ADR 0011). Completing and cancelling: whoever may edit the
 * property, only while the task is planned.
 */
class MaintenanceTaskPolicy
{
    public function __construct(private readonly PropertyAccess $access) {}

    public function view(User $user, MaintenanceTask $task): Response
    {
        return $this->access->canView($user, $task->property) ? Response::allow() : Response::denyAsNotFound();
    }

    public function complete(User $user, MaintenanceTask $task): Response
    {
        if ($this->view($user, $task)->denied()) {
            return Response::denyAsNotFound();
        }

        if (! $this->access->canEdit($user, $task->property)) {
            return Response::deny('Je mag dit onderhoud niet afsluiten.');
        }

        return $task->isPlanned() ? Response::allow() : Response::deny('Deze taak is al afgesloten.');
    }

    public function cancel(User $user, MaintenanceTask $task): Response
    {
        return $this->complete($user, $task);
    }

    /** Add documents (invoice, certificate, photo) to a task, also after completion. */
    public function attachDocument(User $user, MaintenanceTask $task): Response
    {
        if ($this->view($user, $task)->denied()) {
            return Response::denyAsNotFound();
        }

        return $this->access->canEdit($user, $task->property) ? Response::allow() : Response::deny('Je mag geen documenten toevoegen.');
    }
}
