<?php

declare(strict_types=1);

namespace App\Modules\Business\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessInvitation;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Business\Support\RoleTemplates;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Resend an invitation (Phase 19, F19.6): a NEW token replaces
 * the old hash (the previous link stops working immediately),
 * the expiry restarts, and the attempt is rate-limited per
 * invited email and per business. Only a pending invitation can
 * be resent; an Owner invitation only by an owner. Mail is sent
 * by the caller after commit, exactly like the first invite.
 *
 * @return array{invitation: BusinessInvitation, raw_token: string}
 */
final class ResendInvitationAction extends Action
{
    /** @return array{invitation: BusinessInvitation, raw_token: string} */
    protected function handle(mixed ...$args): array
    {
        /** @var Business $business */
        /** @var User $actor */
        /** @var BusinessInvitation $invitation */
        [$business, $actor, $invitation] = $args;

        $invitation = BusinessInvitation::query()
            ->where('business_id', $business->getKey())
            ->whereKey($invitation->getKey())
            ->lockForUpdate()
            ->firstOrFail();

        if (! $invitation->isPending()) {
            throw ValidationException::withMessages([
                'invitation' => trans('members.invitation_'.$invitation->state()),
            ]);
        }

        if ($invitation->role?->template === RoleTemplates::TEMPLATE_OWNER
            && ! app(PermissionService::class)->isOwnerOf($actor, $business)) {
            throw ValidationException::withMessages([
                'invitation' => trans('members.owner_only_by_owner'),
            ]);
        }

        $emailKey = 'invitation-resend-email:'.hash('sha256', $invitation->email);
        $businessKey = 'invitation-resend-business:'.$business->getKey();

        if (RateLimiter::tooManyAttempts(
            $emailKey,
            max(1, (int) config('platform.invitation_resend_per_email_per_hour', 5)),
        ) || RateLimiter::tooManyAttempts(
            $businessKey,
            max(1, (int) config('platform.invitation_resend_per_business_per_hour', 30)),
        )) {
            throw ValidationException::withMessages([
                'invitation' => trans('members.invitation_resend_rate_limited'),
            ]);
        }

        RateLimiter::hit($emailKey, 3600);
        RateLimiter::hit($businessKey, 3600);

        $rawToken = Str::random(64);

        $invitation->update([
            'token_hash' => BusinessInvitation::hashToken($rawToken),
            'expires_at' => now()->addDays(
                max(1, (int) config('platform.invitation_expiry_days', 7)),
            ),
        ]);

        AuditLogger::record('members.invitation_resent', $invitation, [
            'email' => ['old' => null, 'new' => $invitation->email],
            'expires_at' => ['old' => null, 'new' => $invitation->expires_at->toIso8601String()],
        ], $actor, $business->getKey());

        return ['invitation' => $invitation, 'raw_token' => $rawToken];
    }
}
