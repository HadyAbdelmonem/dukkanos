<?php

declare(strict_types=1);

namespace App\Modules\Business\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashSessionHandover;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Confirms a drawer handover (F9.2, E9.3): the incoming holder
 * counts the drawer and confirms with their own count. Only
 * then does the session's holder switch — the outgoing and
 * incoming counts, both identities and both timestamps stay on
 * the handover row forever.
 */
final class ConfirmCashSessionHandoverAction extends Action
{
    protected function handle(mixed ...$args): CashSessionHandover
    {
        /** @var Business $business */
        /** @var CashSessionHandover $handover */
        /** @var string $count */
        /** @var User $actor */
        [$business, $handover, $count, $actor] = $args;

        if ((int) $handover->business_id !== (int) $business->getKey()) {
            throw ValidationException::withMessages([
                'handover' => trans('cash_sessions.handover_foreign'),
            ]);
        }

        if (! $handover->isPending()) {
            throw ValidationException::withMessages([
                'status' => trans('cash_sessions.handover_not_pending'),
            ]);
        }

        if ((int) $handover->incoming_user_id !== (int) $actor->getKey()) {
            throw ValidationException::withMessages([
                'incoming_user_id' => trans('cash_sessions.handover_not_incoming'),
            ]);
        }

        $amount = BigDecimal::of($count);

        if ($amount->isNegative()) {
            throw ValidationException::withMessages([
                'incoming_count' => trans('cash_sessions.count_negative'),
            ]);
        }

        return DB::transaction(function () use ($business, $handover, $amount, $actor): CashSessionHandover {
            $handover->update([
                'incoming_count' => (string) $amount->toScale(4),
                'confirmed_at' => CarbonImmutable::now(),
                'status' => CashSessionHandover::STATUS_CONFIRMED,
            ]);

            $handover->session()->update([
                'current_holder_id' => $actor->getKey(),
            ]);

            AuditLogger::record('cash_session.handover_confirmed', $handover->fresh(), [
                'outgoing_count' => $handover->outgoing_count,
                'incoming_count' => (string) $amount->toScale(4),
            ], $actor, (int) $business->getKey());

            return $handover->fresh();
        });
    }
}
