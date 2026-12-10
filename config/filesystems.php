<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default Filesystem Disk
    |--------------------------------------------------------------------------
    |
    | Here you may specify the default filesystem disk that should be used
    | by the framework. The "local" disk, as well as a variety of cloud
    | based disks are available to your application for file storage.
    |
    */

    'default' => env('FILESYSTEM_DISK', 'local'),

    /*
    |--------------------------------------------------------------------------
    | Filesystem Disks
    |--------------------------------------------------------------------------
    |
    | Below you may configure as many filesystem disks as necessary, and you
    | may even configure multiple disks for the same driver. Examples for
    | most supported storage drivers are configured here for reference.
    |
    | Supported drivers: "local", "ftp", "sftp", "s3"
    |
    */

    'disks' => [

        // Private documents (ADR 0004). Never public, never served directly: every download goes
        // through DocumentController after a policy check. Local development: a directory outside
        // the webroot. Staging/production (DOCUMENTS_STORAGE=s3): a private S3-compatible bucket of
        // any provider (ADR 0015). Objects are written without a public ACL.
        'documents' => env('DOCUMENTS_STORAGE', 'local') === 's3' ? [
            'driver' => 's3',
            'key' => env('DOCUMENTS_S3_KEY'),
            'secret' => env('DOCUMENTS_S3_SECRET'),
            'region' => env('DOCUMENTS_S3_REGION', 'eu-central-1'),
            'bucket' => env('DOCUMENTS_S3_BUCKET'),
            'endpoint' => env('DOCUMENTS_S3_ENDPOINT'),
            'use_path_style_endpoint' => (bool) env('DOCUMENTS_S3_PATH_STYLE', false),
            'visibility' => 'private',
            'throw' => true,
            'report' => false,
        ] : [
            'driver' => 'local',
            'root' => storage_path('app/private/documents'),
            'visibility' => 'private',
            'serve' => false,
            'throw' => true,
            'report' => false,
        ],

        // Encrypted database backups (ADR 0015). Production: a SEPARATE bucket, preferably at another
        // provider or region than the server, with credentials that can write but not delete
        // (retention by the bucket's lifecycle rule). Locally a private directory.
        'backups' => env('BACKUP_STORAGE', 'local') === 's3' ? [
            'driver' => 's3',
            'key' => env('BACKUP_S3_KEY'),
            'secret' => env('BACKUP_S3_SECRET'),
            'region' => env('BACKUP_S3_REGION', 'eu-central-1'),
            'bucket' => env('BACKUP_S3_BUCKET'),
            'endpoint' => env('BACKUP_S3_ENDPOINT'),
            'use_path_style_endpoint' => (bool) env('BACKUP_S3_PATH_STYLE', false),
            'visibility' => 'private',
            'throw' => true,
            'report' => false,
        ] : [
            'driver' => 'local',
            'root' => storage_path('app/private/backups'),
            'visibility' => 'private',
            'serve' => false,
            'throw' => true,
            'report' => false,
        ],

        'local' => [
            'driver' => 'local',
            'root' => storage_path('app/private'),
            // Never expose private files through Laravel's built-in signed-URL route.
            // Downloads must go through a controller with a policy check (SECURITY.md §5).
            'serve' => false,
            'throw' => false,
            'report' => false,
        ],

        'public' => [
            'driver' => 'local',
            'root' => storage_path('app/public'),
            'url' => rtrim((string) env('APP_URL', 'http://localhost'), '/').'/storage',
            'visibility' => 'public',
            'throw' => false,
            'report' => false,
        ],

        's3' => [
            'driver' => 's3',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_DEFAULT_REGION'),
            'bucket' => env('AWS_BUCKET'),
            'url' => env('AWS_URL'),
            'endpoint' => env('AWS_ENDPOINT'),
            'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
            'throw' => false,
            'report' => false,
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Symbolic Links
    |--------------------------------------------------------------------------
    |
    | Here you may configure the symbolic links that will be created when the
    | `storage:link` Artisan command is executed. The array keys should be
    | the locations of the links and the values should be their targets.
    |
    */

    'links' => [
        public_path('storage') => storage_path('app/public'),
    ],

];
