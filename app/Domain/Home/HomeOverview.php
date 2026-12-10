<?php

namespace App\Domain\Home;

use App\Domain\Access\PropertyAccess;
use App\Domain\Documents\DocumentAccess;
use App\Domain\Documents\Enums\DocumentVisibility;
use App\Domain\Maintenance\Enums\MaintenanceTaskStatus;
use App\Domain\WorkOrders\Enums\WorkOrderStatus;
use App\Models\MaintenanceTask;
use App\Models\Property;
use App\Models\PropertyInvitation;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Data for the Home dashboard (Sprint 9, ADR 0013): one card per property the user owns or
 * belongs to, and the open invitations for their own verified e-mail address. Every count goes
 * through the same access rules as the property page, so a card never shows more than the page.
 */
class HomeOverview
{
    /** Upper bound on cards; a household with more properties uses the property list. */
    private const MAX_HOMES = 50;

    public function __construct(
        private readonly PropertyAccess $access,
        private readonly DocumentAccess $documents,
    ) {}

    /**
     * One card per home, in a fixed number of queries however many homes there are (Sprint 11
     * performance check): counts come from withCount and the next task from one DISTINCT ON query.
     *
     * @return list<array<string, mixed>>
     */
    public function homes(User $user): array
    {
        $properties = $this->access->personalProperties($user)
            ->with([
                'ownerships' => fn ($query) => $query->where('user_id', $user->id)->current(),
                'memberships' => fn ($query) => $query->where('user_id', $user->id)->active(),
            ])
            ->withCount([
                'assets as active_asset_count' => fn (Builder $query) => $query->whereNull('archived_at'),
                'workOrders as open_work_order_count' => fn (Builder $query) => $query->whereIn('status', WorkOrderStatus::openValues()),
                'maintenanceTasks as overdue_task_count' => fn (Builder $query) => $query->where('status', MaintenanceTaskStatus::Planned->value)->where('due_on', '<', today()),
                'documents as owner_document_count' => fn (Builder $query) => $query->whereNull('purged_at')->whereNull('archived_at'),
                'documents as shared_document_count' => fn (Builder $query) => $query->whereNull('purged_at')->whereNull('archived_at')->where('visibility', DocumentVisibility::All->value),
            ])
            ->orderByRaw('archived_at is not null')
            ->orderBy('name')
            ->limit(self::MAX_HOMES)
            ->get();

        $nextTasks = MaintenanceTask::query()
            ->with('plan')
            ->whereIn('property_id', $properties->modelKeys())
            ->planned()
            ->selectRaw('distinct on (property_id) maintenance_tasks.*')
            ->orderBy('property_id')
            ->orderBy('due_on')
            ->get()
            ->keyBy('property_id');

        // A household member who also works for a company may see that company's own uploads
        // (DocumentAccess); only then is the document count asked per property.
        $worksForCompany = $user->memberships()->where('status', 'active')->exists();

        return array_values($properties->map(fn (Property $property) => $this->card(
            $user,
            $property,
            $nextTasks->get($property->id),
            $worksForCompany,
        ))->all());
    }

    /** A withCount() result. */
    private function counted(Property $property, string $attribute): int
    {
        $value = $property->getAttribute($attribute);

        return is_numeric($value) ? (int) $value : 0;
    }

    /**
     * Open invitations for the user's verified e-mail address. Only the property name and the
     * role are shown, never the address or who else was invited.
     *
     * @return list<array<string, mixed>>
     */
    public function invitations(User $user): array
    {
        return array_values(PropertyInvitation::query()
            ->pendingFor($user)
            ->with(['property', 'invitedBy'])
            ->orderBy('expires_at')
            ->get()
            ->map(fn (PropertyInvitation $invitation) => [
                'id' => $invitation->id,
                'propertyName' => $invitation->property->name,
                'roleLabel' => $invitation->role->label(),
                'isOwnerInvitation' => $invitation->role->isOwner(),
                'invitedBy' => $invitation->invitedBy?->name,
                'expiresAt' => $invitation->expires_at->toIso8601String(),
            ])
            ->all());
    }

    /**
     * @return array<string, mixed>
     */
    private function card(User $user, Property $property, ?MaintenanceTask $next, bool $worksForCompany): array
    {
        // Personal properties: the user is a current owner or an active member (eager loaded).
        $isOwner = $property->ownerships->isNotEmpty();

        $documentCount = match (true) {
            $isOwner => $this->counted($property, 'owner_document_count'),
            $worksForCompany => $this->documents->visible($user, $property)->whereNull('archived_at')->count(),
            default => $this->counted($property, 'shared_document_count'),
        };

        return [
            'id' => $property->id,
            'name' => $property->name,
            'city' => $property->city,
            'isOwner' => $isOwner,
            'relation' => $isOwner ? 'Eigenaar' : ($property->memberships->first()?->role->label() ?? ''),
            'isArchived' => $property->isArchived(),
            'assetCount' => $this->counted($property, 'active_asset_count'),
            'documentCount' => $documentCount,
            // Owners and members see every work order on their home (WorkOrderAccess::onProperty).
            'openWorkOrderCount' => $this->counted($property, 'open_work_order_count'),
            'overdueTaskCount' => $this->counted($property, 'overdue_task_count'),
            'nextTask' => $next === null ? null : [
                'title' => $next->plan->title,
                'dueOn' => $next->due_on->toDateString(),
                'isOverdue' => $next->isOverdue(),
            ],
        ];
    }
}
