<?php

declare(strict_types=1);

namespace App\Modules\Business\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;

/**
 * Reactivate a suspended member (F2.4). The member's roles are
 * untouched — suspension never removes assignments.
 */
final class ReactivateMemberAction extends Action
{
    protected function handle(mixed ...$args): BusinessMember
    {
        /** @var BusinessMember $member */
        /** @var User $actor */
        [$member, $actor] = $args;

        $member->update(['status' => BusinessMember::STATUS_ACTIVE]);

        AuditLogger::record('members.reactivated', $member, [], $actor, $member->business_id);

        return $member;
    }
}
