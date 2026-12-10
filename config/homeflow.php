<?php

/*
|--------------------------------------------------------------------------
| HomeFlow domain configuration
|--------------------------------------------------------------------------
|
| Business settings that must not be hardcoded (CLAUDE.md: codekwaliteit).
|
*/

return [

    'invitations' => [
        // How long an organization invitation link stays valid (product decision, Sprint 1).
        'expire_hours' => (int) env('HOMEFLOW_INVITATION_EXPIRE_HOURS', 72),
    ],

    // Malware scan of uploaded documents (ADR 0017). "clamav" in staging and production; "fake"
    // (flags only the EICAR test string) for local development and tests, never in production.
    'malware' => [
        'driver' => env('HOMEFLOW_MALWARE_DRIVER', 'fake'),
        'clamav' => [
            'host' => env('CLAMAV_HOST', 'clamav'),
            'port' => (int) env('CLAMAV_PORT', 3310),
            'timeout' => (int) env('CLAMAV_TIMEOUT', 60),
        ],
    ],

    // Public marketing site, hosted separately (ADR 0018).
    'marketing' => [
        // Where demo requests are mailed; empty = only stored.
        'sales_email' => env('HOMEFLOW_SALES_EMAIL', ''),
        // Shown under the prices on the site, e.g. whether they include VAT (open decision).
        'price_note' => env('HOMEFLOW_PRICE_NOTE', ''),
        // Demo requests are deleted after this many days (model:prune, daily).
        'retention_days' => (int) env('HOMEFLOW_DEMO_REQUEST_RETENTION_DAYS', 365),
    ],

    'documents' => [
        // Storage disk for private documents (config/filesystems.php, ADR 0004).
        'disk' => env('DOCUMENTS_DISK', 'documents'),
        // Maximum upload size in kilobytes (product decision, Sprint 5: 20 MB).
        'max_kb' => (int) env('HOMEFLOW_DOCUMENT_MAX_KB', 20480),
        // Allowed types: extension => MIME types detected from the file content (Sprint 5).
        'types' => [
            'pdf' => ['application/pdf'],
            'jpg' => ['image/jpeg'],
            'jpeg' => ['image/jpeg'],
            'png' => ['image/png'],
            'webp' => ['image/webp'],
            'heic' => ['image/heic', 'image/heif'],
            'heif' => ['image/heic', 'image/heif'],
        ],
        // Types a browser can show safely inline (preview). HEIC is download only.
        'previewable' => ['application/pdf', 'image/jpeg', 'image/png', 'image/webp'],
    ],

    // Maintenance reminders (Sprint 7, ADR 0011). Mails go to the property's owners.
    'maintenance' => [
        'remind_days_before' => (int) env('HOMEFLOW_MAINTENANCE_REMIND_DAYS_BEFORE', 14),
        'overdue_days_after' => (int) env('HOMEFLOW_MAINTENANCE_OVERDUE_DAYS_AFTER', 7),
    ],

    // Billing (Sprint 10, ADR 0014). Plans, prices and limits live in the database.
    'billing' => [
        // 'mollie' talks to the Mollie API; 'fake' is a local checkout for development and tests
        // and is refused in production.
        'driver' => env('HOMEFLOW_BILLING_DRIVER', 'fake'),
        'trial_days' => (int) env('HOMEFLOW_BILLING_TRIAL_DAYS', 14),
        // The plan whose limits apply during the trial.
        'trial_plan' => env('HOMEFLOW_BILLING_TRIAL_PLAN', 'starter'),
        // Days of normal use after a failed renewal, or after the period ended without a payment.
        'grace_days' => (int) env('HOMEFLOW_BILLING_GRACE_DAYS', 7),
    ],

    // Backups and monitoring (Sprint 11, ADR 0015).
    'backup' => [
        // Public age key ("age1..."); the private key is kept offline, never on the server.
        // Empty: no backups (local development).
        'age_recipient' => env('BACKUP_AGE_RECIPIENT', ''),
        'retention_days' => (int) env('BACKUP_RETENTION_DAYS', 30),
        // Daily backups; monitoring alerts when the last success is older than this.
        'max_age_hours' => (int) env('BACKUP_MAX_AGE_HOURS', 26),
    ],

    'health' => [
        // Bearer token for /health/details. Empty: the endpoint does not exist (404).
        'token' => env('HOMEFLOW_HEALTH_TOKEN', ''),
        // Fail when the free space on the server's storage volume drops below this percentage.
        'min_free_disk_percent' => (int) env('HOMEFLOW_HEALTH_MIN_FREE_DISK_PERCENT', 10),
    ],

];
