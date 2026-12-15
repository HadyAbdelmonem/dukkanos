<?php

declare(strict_types=1);

namespace App\Modules\Business\Services;

use App\Modules\Business\Models\Business;

/**
 * The F12.12 release gate (E12.22). Drive stays DISABLED until TWO
 * independent locks are open: the deploy switch
 * (`BACKUP_DRIVE_ENABLED`, default false) AND a recorded written
 * approval from Google (`BusinessSettings.drive_approval_ref`).
 * Either one alone still refuses — the gate is the feature, and it
 * must never be bypassable from one side only.
 */
final class DriveDestinationGate
{
    public function isOpen(Business $business): bool
    {
        return $this->configEnabled() && $this->approvalRecorded($business);
    }

    public function configEnabled(): bool
    {
        return (bool) config('backup.drive_enabled');
    }

    public function approvalRecorded(Business $business): bool
    {
        // A FRESH query, never the loaded relation: the factory
        // seeds load `settings` onto the model at creation time,
        // and a Business instance that was loaded before the
        // approval was recorded would otherwise keep answering
        // "no approval" forever (found by the F12.12 tests — the
        // seeded relation stayed stale after the update).
        $settings = $business->settings()->first();

        return $settings !== null
            && $settings->drive_approval_ref !== null
            && trim($settings->drive_approval_ref) !== '';
    }

    /** The connect flow additionally needs the OAuth credentials configured. */
    public function canConnect(Business $business): bool
    {
        return $this->isOpen($business)
            && (string) config('backup.drive_client_id') !== ''
            && (string) config('backup.drive_client_secret') !== '';
    }

    /** The lang key the backups center shows for the current gate state. */
    public function reason(Business $business): string
    {
        if (! $this->configEnabled()) {
            return 'backups.drive_gate_config';
        }

        if (! $this->approvalRecorded($business)) {
            return 'backups.drive_gate_approval';
        }

        return 'backups.drive_gate_open';
    }
}
