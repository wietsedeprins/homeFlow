<?php

namespace App\Domain\Properties\Actions;

use App\Domain\Access\PropertyAccess;
use App\Models\PropertyOwnership;
use App\Models\User;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EndOwnership
{
    public function __construct(
        private readonly PropertyAccess $access,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * End an ownership: an owner removing a co-owner, or an owner stepping down themselves.
     * A property always keeps at least one owner. The row stays as history.
     */
    public function handle(User $actor, PropertyOwnership $ownership): void
    {
        if (! $this->access->canManageAccess($actor, $ownership->property)) {
            throw new AuthorizationException('Alleen een eigenaar kan eigenaars verwijderen.');
        }

        DB::transaction(function () use ($actor, $ownership) {
            $current = PropertyOwnership::query()
                ->where('property_id', $ownership->property_id)
                ->current()
                ->lockForUpdate()
                ->get();

            if (! $current->contains('id', $ownership->id)) {
                throw ValidationException::withMessages(['owner' => 'Deze persoon is geen eigenaar meer.']);
            }

            if ($current->count() < 2) {
                throw ValidationException::withMessages([
                    'owner' => 'Een woning heeft altijd minstens één eigenaar nodig. Nodig eerst een andere eigenaar uit.',
                ]);
            }

            $ownership->valid_until = now();
            $ownership->ended_by_user_id = $actor->id;
            $ownership->save();

            $this->audit->record(AuditEvent::PROPERTY_OWNERSHIP_ENDED, $actor, null, $ownership, [
                'property_id' => $ownership->property_id,
                'user_id' => $ownership->user_id,
                'self' => $ownership->user_id === $actor->id,
            ]);
        });
    }
}
