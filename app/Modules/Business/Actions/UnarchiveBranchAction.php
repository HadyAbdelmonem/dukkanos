<?php

declare(strict_types=1);

namespace App\Modules\Business\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Branch;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;

/**
 * Unarchive a branch (fix-v2 item 3): the reverse of
 * ArchiveBranchAction, so an archived branch can be brought
 * back without recreating it (and losing its history links).
 */
final class UnarchiveBranchAction extends Action
{
    protected function handle(mixed ...$args): Branch
    {
        /** @var Branch $branch */
        /** @var User $actor */
        [$branch, $actor] = $args;

        $oldStatus = $branch->status;

        $branch->update(['status' => Branch::STATUS_ACTIVE]);

        AuditLogger::record('branch.unarchived', $branch, [
            'status' => ['old' => $oldStatus, 'new' => Branch::STATUS_ACTIVE],
        ], $actor, $branch->business_id);

        return $branch;
    }
}
