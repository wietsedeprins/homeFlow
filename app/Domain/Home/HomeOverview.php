<?php

namespace App\Domain\Home;

use App\Domain\Access\PropertyAccess;
use App\Domain\Documents\DocumentAccess;
use App\Domain\WorkOrders\WorkOrderAccess;
use App\Models\MaintenanceTask;
use App\Models\Property;
use App\Models\PropertyInvitation;
use App\Models\User;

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
        private readonly WorkOrderAccess $workOrders,
    ) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function homes(User $user): array
    {
        $properties = $this->access->personalProperties($user)
            ->orderByRaw('archived_at is not null')
            ->orderBy('name')
            ->limit(self::MAX_HOMES)
            ->get();

        return array_values($properties->map(fn (Property $property) => $this->card($user, $property))->all());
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
    private function card(User $user, Property $property): array
    {
        $isOwner = $this->access->isOwner($user, $property);

        $tasks = MaintenanceTask::query()
            ->with('plan')
            ->where('property_id', $property->id)
            ->planned()
            ->orderBy('due_on');

        $next = (clone $tasks)->first();

        return [
            'id' => $property->id,
            'name' => $property->name,
            'city' => $property->city,
            'isOwner' => $isOwner,
            'relation' => $isOwner ? 'Eigenaar' : $this->memberRoleLabel($user, $property),
            'isArchived' => $property->isArchived(),
            'assetCount' => $property->assets()->notArchived()->count(),
            'documentCount' => $this->documents->visible($user, $property)->whereNull('archived_at')->count(),
            'openWorkOrderCount' => $this->workOrders->onProperty($user, $property)->open()->count(),
            'overdueTaskCount' => (clone $tasks)->where('due_on', '<', today())->count(),
            'nextTask' => $next === null ? null : [
                'title' => $next->plan->title,
                'dueOn' => $next->due_on->toDateString(),
                'isOverdue' => $next->isOverdue(),
            ],
        ];
    }

    private function memberRoleLabel(User $user, Property $property): string
    {
        $membership = $property->memberships()->active()->where('user_id', $user->id)->first();

        return $membership?->role->label() ?? '';
    }
}
