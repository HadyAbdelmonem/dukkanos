<?php

declare(strict_types=1);

return [
    /*
    | The backup destination (F12.11). `local` writes the encrypted
    | backup files under storage/app/backups/{business_id}/. The
    | object-storage driver (R2/B2) plugs into the BackupDestination
    | contract when the provider choice is made (Phase 0 gate: choice
    | open) — set the driver class here, no engine change needed.
    */
    'destination' => env('BACKUP_DESTINATION', 'local'),

    /*
    | The Google Drive release gate (F12.12, E12.22). Drive stays
    | DISABLED until BOTH this switch is on AND the business has a
    | recorded written approval from Google
    | (`business_settings.drive_approval_ref`). Either one alone
    | still refuses. The OAuth client credentials come from the
    | Google Cloud project (not created yet); without them the
    | connect flow refuses even when the gate is open.
    */
    'drive_enabled' => env('BACKUP_DRIVE_ENABLED', false),

    'drive_client_id' => env('GOOGLE_DRIVE_CLIENT_ID'),

    'drive_client_secret' => env('GOOGLE_DRIVE_CLIENT_SECRET'),

    /*
    | The staging connection used by the restore verification
    | (F12.11, E12.18). In tests the verification copies the live
    | SQLite file to a scratch file and restores into it. In
    | production this is a dedicated staging database connection
    | (assumed migrated) that the verification truncates and restores
    | into per run.
    */
    'staging_connection' => env('BACKUP_STAGING_CONNECTION', 'backup_staging'),

    /*
    | Tables that are never snapshotted, even though they carry a
    | business_id column: the backup catalogue itself (restoring it
    | would delete the restore being performed) and the alert
    | evaluation state, which is derived.
    */
    'excluded_tables' => [
        'backup_points',
        'backup_restores',
    ],
];
