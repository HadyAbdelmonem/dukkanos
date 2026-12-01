<?php

declare(strict_types=1);

namespace App\Modules\Business\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;
use Illuminate\Validation\ValidationException;

/**
 * Decline an invite (F2.4). Only the invited user themself can
 * decline; the row is kept with status `declined` so the inviter
 * can see the outcome.
 */
final class DeclineInviteAction extends Action
{
    protected function handle(mixed ...$args): BusinessMember
    {
        /** @var BusinessMember $member */
        /** @var User $actor */
        [$member, $actor] = $args;

        if ($member->user_id !== $actor->getKey()) {
            throw ValidationException::withMessages([
                'member' => trans('members.not_your_invite'),
            ]);
        }

        if ($member->status !== BusinessMember::STATUS_INVITED) {
            throw ValidationException::withMessages([
                'member' => trans('members.invite_not_pending'),
            ]);
        }

        $member->update(['status' => BusinessMember::STATUS_DECLINED]);

        AuditLogger::record('members.declined', $member, [], $actor, $member->business_id);

        return $member;
    }
}
