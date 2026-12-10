<?php

namespace App\Domain\Properties\Actions;

use App\Models\Property;
use App\Models\User;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;

class UpdateProperty
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Authorization happens before this action (PropertyPolicy::update).
     *
     * @param  array{name: string, street: string, house_number: string, unit: ?string, postal_code: string, city: string, country_code: string}  $details
     */
    public function handle(User $actor, Property $property, array $details): Property
    {
        $property->fill($details);
        $changed = array_keys($property->getDirty());

        if ($changed !== []) {
            $property->save();
            // Only the names of the changed fields: addresses are personal data.
            $this->audit->record(AuditEvent::PROPERTY_UPDATED, $actor, null, $property, ['fields' => $changed]);
        }

        return $property;
    }
}
