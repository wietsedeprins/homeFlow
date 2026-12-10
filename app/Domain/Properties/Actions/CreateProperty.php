<?php

namespace App\Domain\Properties\Actions;

use App\Models\Property;
use App\Models\PropertyOwnership;
use App\Models\User;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

class CreateProperty
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Register a property for its owner. The creator becomes its (first) owner.
     *
     * @param  array{name: string, street: string, house_number: string, unit: ?string, postal_code: string, city: string, country_code: string}  $details
     */
    public function handle(User $owner, array $details): Property
    {
        return DB::transaction(function () use ($owner, $details) {
            $property = new Property($details);
            $property->created_by_user_id = $owner->id;
            $property->save();

            $ownership = new PropertyOwnership;
            $ownership->property_id = $property->id;
            $ownership->user_id = $owner->id;
            $ownership->valid_from = now();
            $ownership->save();

            $this->audit->record(AuditEvent::PROPERTY_CREATED, $owner, null, $property);

            return $property;
        });
    }
}
