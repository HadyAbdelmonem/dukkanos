<?php

declare(strict_types=1);

namespace App\Modules\Business\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Business\Models\CashSession;
use App\Modules\Business\Models\CashSessionHandover;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Submits a drawer handover (F9.2, E9.3): the current holder
 * counts the drawer and submits the count. The holder switches
 * to the incoming user only when they confirm with their own
 * count (ConfirmCashSessionHandoverAction) — until then the
 * drawer is in transition and a second handover or a close
 * submit is refused.
 */
final class SubmitCashSessionHandoverAction extends Action
{
    protected function handle(mixed ...$args): CashSessionHandover
    {
        /** @var Business $business */
        /** @var CashSession $session */
        /** @var User $incoming */
        /** @var string $count */
        /** @var User $actor */
        [$business, $session, $incoming, $count, $actor] = $args;

        if ((int) $session->business_id !== (int) $business->getKey()) {
            throw ValidationException::withMessages([
                'session' => trans('cash_sessions.session_foreign'),
            ]);
        }

        if (! $session->isOpen()) {
            throw ValidationException::withMessages([
                'status' => trans('cash_sessions.session_not_open'),
            ]);
        }

        if ((int) $session->current_holder_id !== (int) $actor->getKey()) {
            throw ValidationException::withMessages([
                'outgoing_user_id' => trans('cash_sessions.handover_not_holder'),
            ]);
        }

        if ((int) $incoming->getKey() === (int) $actor->getKey()) {
            throw ValidationException::withMessages([
                'incoming_user_id' => trans('cash_sessions.handover_same_user'),
            ]);
        }

        $incomingIsMember = BusinessMember::query()
            ->where('business_id', $business->getKey())
            ->where('user_id', $incoming->getKey())
            ->where('status', BusinessMember::STATUS_ACTIVE)
            ->exists();

        if (! $incomingIsMember) {
            throw ValidationException::withMessages([
                'incoming_user_id' => trans('cash_sessions.handover_incoming_foreign'),
            ]);
        }

        $pending = CashSessionHandover::query()
            ->where('cash_session_id', $session->getKey())
            ->where('status', CashSessionHandover::STATUS_PENDING)
            ->exists();

        if ($pending) {
            throw ValidationException::withMessages([
                'status' => trans('cash_sessions.handover_pending'),
            ]);
        }

        $amount = BigDecimal::of($count);

        if ($amount->isNegative()) {
            throw ValidationException::withMessages([
                'outgoing_count' => trans('cash_sessions.count_negative'),
            ]);
        }

        return DB::transaction(function () use ($business, $session, $incoming, $amount, $actor): CashSessionHandover {
            $handover = CashSessionHandover::create([
                'business_id' => $business->getKey(),
                'cash_session_id' => $session->getKey(),
                'outgoing_user_id' => $actor->getKey(),
                'incoming_user_id' => $incoming->getKey(),
                'outgoing_count' => (string) $amount->toScale(4),
                'submitted_at' => CarbonImmutable::now(),
                'status' => CashSessionHandover::STATUS_PENDING,
            ]);

            AuditLogger::record('cash_session.handover_submitted', $handover, [
                'session_number' => $session->session_number,
                'outgoing_count' => (string) $amount->toScale(4),
                'incoming_user_id' => $incoming->getKey(),
            ], $actor, (int) $business->getKey());

            return $handover;
        });
    }
}
