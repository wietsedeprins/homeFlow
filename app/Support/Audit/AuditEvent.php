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

    public const ORGANIZATION_CREATED = 'organization.created';

    public const ORGANIZATION_UPDATED = 'organization.updated';

    public const INVITATION_CREATED = 'organization.invitation_created';

    public const INVITATION_REVOKED = 'organization.invitation_revoked';

    public const INVITATION_ACCEPTED = 'organization.invitation_accepted';

    public const MEMBER_ROLE_CHANGED = 'organization.member_role_changed';

    public const MEMBER_REMOVED = 'organization.member_removed';

    public const MEMBER_LEFT = 'organization.member_left';
}
