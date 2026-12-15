<?php

declare(strict_types=1);

namespace App\Modules\Business\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;
use Illuminate\Validation\ValidationException;

/**
 * Archive a business (F2.3). Archiving a business archives its
 * branches too, in the same transaction. Nothing is hard-deleted:
 * the business, its branches and their history stay in place.
 */
final class ArchiveBusinessAction extends Action
{
    protected function handle(mixed ...$args): Business
    {
        /** @var Business $business */
        /** @var User $actor */
        [$business, $actor] = $args;

        // A suspended shop (Phase 17, F17.5) cannot be archived
        // out of its suspension; only the platform console
        // reactivates it.
        if ($business->isSuspended()) {
            throw ValidationException::withMessages([
                'status' => trans('platform.shop_suspended_message'),
            ]);
        }

        $archivedBranches = $business->branches()->active()->count();

        $business->branches()->active()->update(['status' => Business::STATUS_ARCHIVED]);

        $business->update(['status' => Business::STATUS_ARCHIVED]);

        AuditLogger::record('business.archived', $business, [
            'status' => ['old' => Business::STATUS_ACTIVE, 'new' => Business::STATUS_ARCHIVED],
            'branches_archived' => $archivedBranches,
        ], $actor, $business->getKey());

        return $business;
    }
}
