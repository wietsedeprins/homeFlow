<?php

namespace App\Domain\Customers\Actions;

use App\Domain\Access\PropertyAccess;
use App\Models\Customer;
use App\Models\OrganizationMember;
use App\Models\Property;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Link a customer to a property (ADR 0007). A link is bookkeeping for the organization: it
 * never gives access. Only properties the organization can access right now may be linked.
 */
class LinkCustomerProperty
{
    public function __construct(
        private readonly PropertyAccess $access,
        private readonly AuditLogger $audit,
    ) {}

    public function link(OrganizationMember $membership, Customer $customer, string $propertyId): Property
    {
        $property = $this->access->sharedWith($membership)->whereKey($propertyId)->first();

        if ($property === null) {
            // Same message whether the property exists or not: no information about other properties.
            throw ValidationException::withMessages(['property_id' => 'Kies een woning waartoe je organisatie toegang heeft.']);
        }

        if ($customer->properties()->whereKey($property->id)->exists()) {
            throw ValidationException::withMessages(['property_id' => 'Deze woning is al gekoppeld aan deze klant.']);
        }

        $customer->properties()->attach($property->id, ['id' => (string) Str::uuid(), 'created_by_user_id' => $membership->user_id]);

        $this->audit->record(AuditEvent::CUSTOMER_PROPERTY_LINKED, $membership->user, $membership->organization, $customer, ['property_id' => $property->id]);

        return $property;
    }

    public function unlink(OrganizationMember $membership, Customer $customer, string $propertyId): void
    {
        $removed = $customer->properties()->detach($propertyId);

        if ($removed > 0) {
            $this->audit->record(AuditEvent::CUSTOMER_PROPERTY_UNLINKED, $membership->user, $membership->organization, $customer, ['property_id' => $propertyId]);
        }
    }
}
