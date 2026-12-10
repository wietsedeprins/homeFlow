<?php

namespace App\Domain\Customers\Actions;

use App\Models\Customer;
use App\Models\OrganizationMember;
use App\Models\User;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;

/**
 * Create and update customers. Authorization happens before this action (CustomerPolicy);
 * the organization always comes from the current organization context, never from input.
 */
class SaveCustomer
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $details  Validated by CustomerRequest.
     */
    public function create(OrganizationMember $membership, array $details): Customer
    {
        $customer = new Customer($details);
        $customer->organization_id = $membership->organization_id;
        $customer->created_by_user_id = $membership->user_id;
        $customer->save();

        $this->audit->record(AuditEvent::CUSTOMER_CREATED, $membership->user, $membership->organization, $customer);

        return $customer;
    }

    /**
     * @param  array<string, mixed>  $details  Validated by CustomerRequest.
     */
    public function update(User $actor, Customer $customer, array $details): Customer
    {
        $customer->fill($details);
        $changed = array_keys($customer->getDirty());

        if ($changed !== []) {
            $customer->save();
            // Field names only: customer details are personal data.
            $this->audit->record(AuditEvent::CUSTOMER_UPDATED, $actor, $customer->organization, $customer, ['fields' => $changed]);
        }

        return $customer;
    }
}
