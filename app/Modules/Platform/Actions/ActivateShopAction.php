<?php

declare(strict_types=1);

namespace App\Modules\Platform\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;
use Illuminate\Validation\ValidationException;

/**
 * Reactivate a suspended shop (Phase 17, F17.5).
 *
 * Restores sign-in and business routes; nothing else changes.
 * Reactivating an already active shop is a no-op with a message
 * — no duplicate audit row. An archived shop stays archived:
 * unarchiving is the shop owner's own action, not the console's.
 *
 * @return array{business: Business, changed: bool}
 */
final class ActivateShopAction extends Action
{
    protected function handle(mixed ...$args): mixed
    {
        /** @var User $actor */
        /** @var Business $business */
        [$actor, $business] = $args;

        $business = Business::query()->lockForUpdate()->findOrFail($business->getKey());

        if ($business->status === Business::STATUS_ACTIVE) {
            return ['business' => $business, 'changed' => false];
        }

        if ($business->isArchived()) {
            throw ValidationException::withMessages([
                'status' => trans('platform.shop_archived_cannot_activate'),
            ]);
        }

        $previousStatus = $business->status;
        $previousReason = $business->suspended_reason;

        $business->forceFill([
            'status' => Business::STATUS_ACTIVE,
            'suspended_at' => null,
            'suspended_reason' => null,
        ])->save();

        AuditLogger::record('platform.shop_activated', $business, [
            'target_business_id' => ['old' => null, 'new' => (int) $business->getKey()],
            'status' => ['old' => $previousStatus, 'new' => Business::STATUS_ACTIVE],
            'previous_suspended_reason' => ['old' => $previousReason, 'new' => null],
        ], $actor, null);

        return ['business' => $business, 'changed' => true];
    }
}
