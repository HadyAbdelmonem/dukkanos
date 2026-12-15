<?php

declare(strict_types=1);

namespace App\Modules\Business\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Branch;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;
use Illuminate\Validation\ValidationException;

/**
 * Unarchive a business (fix-v2 item 3): the reverse of
 * ArchiveBusinessAction. Archiving took the branches down with
 * the business, so unarchiving brings the archived branches back
 * too — the business is usable again in one step, with no
 * separate per-branch recovery needed.
 */
final class UnarchiveBusinessAction extends Action
{
    protected function handle(mixed ...$args): Business
    {
        /** @var Business $business */
        /** @var User $actor */
        [$business, $actor] = $args;

        // A suspended shop (Phase 17, F17.5) is reactivated only
        // from the platform console — unarchiving must never be
        // a side door out of a suspension.
        if ($business->isSuspended()) {
            throw ValidationException::withMessages([
                'status' => trans('platform.shop_suspended_message'),
            ]);
        }

        $oldStatus = $business->status;

        $restoredBranches = $business->branches()
            ->where('status', Branch::STATUS_ARCHIVED)
            ->count();

        $business->branches()
            ->where('status', Branch::STATUS_ARCHIVED)
            ->update(['status' => Branch::STATUS_ACTIVE]);

        $business->update(['status' => Business::STATUS_ACTIVE]);

        AuditLogger::record('business.unarchived', $business, [
            'status' => ['old' => $oldStatus, 'new' => Business::STATUS_ACTIVE],
            'branches_restored' => $restoredBranches,
        ], $actor, $business->getKey());

        return $business;
    }
}
