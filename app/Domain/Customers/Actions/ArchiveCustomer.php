<?php

namespace App\Domain\Customers\Actions;

use App\Domain\Customers\Enums\CustomerStatus;
use App\Models\Customer;
use App\Models\User;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;

/**
 * Archive or restore a customer. Links to properties stay, so a restore brings them back.
 * Authorization happens before this action (CustomerPolicy).
 */
class ArchiveCustomer
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function archive(User $actor, Customer $customer): void
    {
        if ($customer->isArchived()) {
            return;
        }

        $customer->status = CustomerStatus::Archived;
        $customer->archived_at = now();
        $customer->save();

        $this->audit->record(AuditEvent::CUSTOMER_ARCHIVED, $actor, $customer->organization, $customer);
    }

    public function restore(User $actor, Customer $customer): void
    {
        if (! $customer->isArchived()) {
            return;
        }

        $customer->status = CustomerStatus::Active;
        $customer->archived_at = null;
        $customer->save();

        $this->audit->record(AuditEvent::CUSTOMER_RESTORED, $actor, $customer->organization, $customer);
    }
}
