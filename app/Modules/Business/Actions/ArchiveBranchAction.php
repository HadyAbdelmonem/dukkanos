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
 * Archive a branch (F2.3). A business always keeps at least one
 * active branch (the first-run wizard depends on it), so archiving
 * the last active branch of an active business is refused.
 */
final class ArchiveBranchAction extends Action
{
    protected function handle(mixed ...$args): Branch
    {
        /** @var Branch $branch */
        /** @var User $actor */
        [$branch, $actor] = $args;

        /** @var Business $business */
        $business = $branch->business;

        $activeBranches = $business->branches()->active()->count();

        if ($business->status === Business::STATUS_ACTIVE && $activeBranches <= 1) {
            throw ValidationException::withMessages([
                'branch' => trans('business.last_active_branch'),
            ]);
        }

        $branch->update(['status' => Branch::STATUS_ARCHIVED]);

        AuditLogger::record('branch.archived', $branch, [
            'status' => ['old' => Branch::STATUS_ACTIVE, 'new' => Branch::STATUS_ARCHIVED],
        ], $actor, $branch->business_id);

        return $branch;
    }
}
