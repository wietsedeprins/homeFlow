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

];
