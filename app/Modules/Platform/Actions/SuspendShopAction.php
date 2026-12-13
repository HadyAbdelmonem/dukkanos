<?php

declare(strict_types=1);

namespace App\Modules\Platform\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Identity\Models\LoginHistory;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\LoginHistoryRecorder;
use App\Shared\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Suspend a shop (Phase 17, F17.5, P17-ADR-05).
 *
 * A new `suspended` state, distinct from `archived`: frozen and
 * reactivatable, with the reason recorded. Enforcement is
 * server-side in three places: sign-in is refused (LoginAction),
 * live sessions of the shop's members are deleted here (and
 * remember tokens rotated, so a recaller cookie cannot quietly
 * sign them back in), and every business route returns 403
 * (ResolveTenantContext). Nothing is deleted and no document
 * changes.
 *
 * The platform owner's own sessions are never killed here: he
 * must stay signed in to the console to reactivate the shop.
 *
 * Suspending an already suspended shop is a no-op with a
 * message — no duplicate audit row. An archived shop cannot be
 * suspended (it is read-only history, not a frozen tenant).
 *
 * @return array{business: Business, changed: bool, sessions_deleted: int}
 */
final class SuspendShopAction extends Action
{
    protected function handle(mixed ...$args): mixed
    {
        /** @var User $actor */
        /** @var Business $business */
        /** @var string $reason */
        [$actor, $business, $reason] = $args;

        $business = Business::query()->lockForUpdate()->findOrFail($business->getKey());

        if ($business->isSuspended()) {
            return ['business' => $business, 'changed' => false, 'sessions_deleted' => 0];
        }

        if ($business->isArchived()) {
            throw ValidationException::withMessages([
                'reason' => trans('platform.shop_archived_cannot_suspend'),
            ]);
        }

        $previousStatus = $business->status;

        $business->forceFill([
            'status' => Business::STATUS_SUSPENDED,
            'suspended_at' => now(),
            'suspended_reason' => $reason,
        ])->save();

        $memberIds = BusinessMember::query()
            ->where('business_id', $business->getKey())
            ->where('status', BusinessMember::STATUS_ACTIVE)
            ->pluck('user_id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        $sessionsDeleted = 0;

        if ($memberIds !== []) {
            // Never kill the platform owner's console session.
            $killIds = User::query()
                ->whereIn('id', $memberIds)
                ->where('is_platform_owner', false)
                ->pluck('id')
                ->map(fn ($id): int => (int) $id)
                ->all();

            if ($killIds !== []) {
                $killedSessionIds = DB::table('sessions')
                    ->whereIn('user_id', $killIds)
                    ->pluck('id')
                    ->map(fn ($id): string => (string) $id)
                    ->all();

                $sessionsDeleted = DB::table('sessions')
                    ->whereIn('id', $killedSessionIds)
                    ->delete();

                // Phase 21: close their device-history rows.
                app(LoginHistoryRecorder::class)->closeMany(
                    $killedSessionIds,
                    LoginHistory::ENDED_SHOP_SUSPENDED,
                    $actor,
                );

                User::query()->whereIn('id', $killIds)
                    ->update(['remember_token' => null]);
            }
        }

        AuditLogger::record('platform.shop_suspended', $business, [
            'target_business_id' => ['old' => null, 'new' => (int) $business->getKey()],
            'status' => ['old' => $previousStatus, 'new' => Business::STATUS_SUSPENDED],
            'reason' => ['old' => null, 'new' => $reason],
            'sessions_deleted' => ['old' => null, 'new' => $sessionsDeleted],
        ], $actor, null);

        return ['business' => $business, 'changed' => true, 'sessions_deleted' => $sessionsDeleted];
    }
}
