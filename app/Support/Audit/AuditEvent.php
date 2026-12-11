<?php

namespace App\Support\Audit;

/**
 * Names of audited events. Keep these stable: they are stored in audit_logs.event.
 */
final class AuditEvent
{
    public const LOGIN = 'auth.login';

    public const LOGIN_FAILED = 'auth.login_failed';

    public const LOGIN_LOCKOUT = 'auth.lockout';

    public const LOGOUT = 'auth.logout';

    public const REGISTERED = 'auth.registered';

    public const EMAIL_VERIFIED = 'auth.email_verified';

    public const PASSWORD_RESET = 'auth.password_reset';

    public const PASSWORD_CHANGED = 'auth.password_changed';

    public const EMAIL_CHANGED = 'auth.email_changed';

    public const TWO_FACTOR_ENABLED = 'auth.two_factor_enabled';

    public const TWO_FACTOR_CONFIRMED = 'auth.two_factor_confirmed';

    public const TWO_FACTOR_DISABLED = 'auth.two_factor_disabled';

    public const TWO_FACTOR_RECOVERY_CODES_GENERATED = 'auth.two_factor_recovery_codes_generated';

    public const TWO_FACTOR_RECOVERY_CODE_USED = 'auth.two_factor_recovery_code_used';

    public const TWO_FACTOR_FAILED = 'auth.two_factor_failed';

    public const ORGANIZATION_CREATED = 'organization.created';

    public const ORGANIZATION_UPDATED = 'organization.updated';

    public const INVITATION_CREATED = 'organization.invitation_created';

    public const INVITATION_REVOKED = 'organization.invitation_revoked';

    public const INVITATION_ACCEPTED = 'organization.invitation_accepted';

    public const MEMBER_ROLE_CHANGED = 'organization.member_role_changed';

    public const MEMBER_REMOVED = 'organization.member_removed';

    public const MEMBER_LEFT = 'organization.member_left';

    public const PROPERTY_CREATED = 'property.created';

    public const PROPERTY_UPDATED = 'property.updated';

    public const PROPERTY_ARCHIVED = 'property.archived';

    public const PROPERTY_RESTORED = 'property.restored';

    public const PROPERTY_INVITATION_CREATED = 'property.invitation_created';

    public const PROPERTY_INVITATION_REVOKED = 'property.invitation_revoked';

    public const PROPERTY_INVITATION_ACCEPTED = 'property.invitation_accepted';

    public const PROPERTY_INVITATION_DECLINED = 'property.invitation_declined';

    public const PROPERTY_OWNERSHIP_ENDED = 'property.ownership_ended';

    public const PROPERTY_MEMBER_REMOVED = 'property.member_removed';

    public const ACCESS_GRANT_CREATED = 'access_grant.created';

    public const ACCESS_GRANT_ACCEPTED = 'access_grant.accepted';

    public const ACCESS_GRANT_REVOKED = 'access_grant.revoked';

    public const CUSTOMER_CREATED = 'customer.created';

    public const CUSTOMER_UPDATED = 'customer.updated';

    public const CUSTOMER_ARCHIVED = 'customer.archived';

    public const CUSTOMER_RESTORED = 'customer.restored';

    public const CUSTOMER_PROPERTY_LINKED = 'customer.property_linked';

    public const CUSTOMER_PROPERTY_UNLINKED = 'customer.property_unlinked';

    public const ASSET_CREATED = 'asset.created';

    public const ASSET_UPDATED = 'asset.updated';

    public const ASSET_ARCHIVED = 'asset.archived';

    public const ASSET_RESTORED = 'asset.restored';

    public const DOCUMENT_UPLOADED = 'document.uploaded';

    public const DOCUMENT_UPDATED = 'document.updated';

    public const DOCUMENT_DOWNLOADED = 'document.downloaded';

    public const DOCUMENT_ARCHIVED = 'document.archived';

    public const DOCUMENT_RESTORED = 'document.restored';

    public const DOCUMENT_PURGED = 'document.purged';

    public const DOCUMENT_MALWARE_DETECTED = 'document.malware_detected';

    public const DOCUMENT_SCAN_FAILED = 'document.scan_failed';

    public const QR_CODE_CREATED = 'qr_code.created';

    public const QR_CODE_REVOKED = 'qr_code.revoked';

    public const MAINTENANCE_PLAN_CREATED = 'maintenance_plan.created';

    public const MAINTENANCE_PLAN_UPDATED = 'maintenance_plan.updated';

    public const MAINTENANCE_PLAN_STOPPED = 'maintenance_plan.stopped';

    public const MAINTENANCE_TASK_COMPLETED = 'maintenance_task.completed';

    public const MAINTENANCE_TASK_CANCELLED = 'maintenance_task.cancelled';

    // Work orders (Sprint 8, ADR 0012). Metadata: ids, statuses and changed field names only.
    public const WORK_ORDER_CREATED = 'work_order.created';

    public const WORK_ORDER_UPDATED = 'work_order.updated';

    public const WORK_ORDER_ASSIGNED = 'work_order.assigned';

    public const WORK_ORDER_STATUS_CHANGED = 'work_order.status_changed';

    // Billing (Sprint 10, ADR 0014). Amounts and plan keys only; no payment details.
    public const BILLING_CHECKOUT_STARTED = 'billing.checkout_started';

    public const BILLING_SUBSCRIPTION_ACTIVATED = 'billing.subscription_activated';

    public const BILLING_PAYMENT_FAILED = 'billing.payment_failed';

    public const BILLING_SUBSCRIPTION_RENEWED = 'billing.subscription_renewed';

    public const BILLING_PLAN_CHANGED = 'billing.plan_changed';

    public const BILLING_SUBSCRIPTION_CANCELLED = 'billing.subscription_cancelled';

    public const BILLING_EXPORT_DOWNLOADED = 'billing.export_downloaded';
}
