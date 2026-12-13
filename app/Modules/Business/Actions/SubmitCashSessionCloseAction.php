<?php

declare(strict_types=1);

namespace App\Modules\Business\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashSession;
use App\Modules\Business\Models\CashSessionHandover;
use App\Modules\Business\Services\CashSessionService;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Submits a session's close count (F9.2, E9.2). The counted
 * closing is either entered directly or derived from a
 * denomination count — never both, never neither. Submitting
 * freezes the window and moves the session to pending_review;
 * the variance is computed server-side and the review decides
 * what happens to it. A close is refused while a handover is
 * pending.
 *
 * @param  array{counted_closing?: string|null, denominations?: array<string, int>|null, variance_reason?: string|null}  $data
 */
final class SubmitCashSessionCloseAction extends Action
{
    protected function handle(mixed ...$args): CashSession
    {
        /** @var Business $business */
        /** @var CashSession $session */
        /** @var array{counted_closing?: string|null, denominations?: array<string, int>|null, variance_reason?: string|null} $data */
        /** @var User $actor */
        [$business, $session, $data, $actor] = $args;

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

        $pendingHandover = CashSessionHandover::query()
            ->where('cash_session_id', $session->getKey())
            ->where('status', CashSessionHandover::STATUS_PENDING)
            ->exists();

        if ($pendingHandover) {
            throw ValidationException::withMessages([
                'status' => trans('cash_sessions.handover_pending'),
            ]);
        }

        $counted = $data['counted_closing'] ?? null;
        $denominations = $data['denominations'] ?? null;

        if ($counted !== null && $denominations !== null) {
            throw ValidationException::withMessages([
                'counted_closing' => trans('cash_sessions.count_or_denominations'),
            ]);
        }

        if ($counted === null && $denominations === null) {
            throw ValidationException::withMessages([
                'counted_closing' => trans('cash_sessions.count_required'),
            ]);
        }

        if ($denominations !== null) {
            if (! CashSessionService::validDenominations($denominations)) {
                throw ValidationException::withMessages([
                    'denominations' => trans('cash_sessions.denominations_invalid'),
                ]);
            }

            $counted = app(CashSessionService::class)->denominationsTotal($denominations);
        }

        $countedAmount = BigDecimal::of((string) $counted);

        if ($countedAmount->isNegative()) {
            throw ValidationException::withMessages([
                'counted_closing' => trans('cash_sessions.count_negative'),
            ]);
        }

        return DB::transaction(function () use ($business, $session, $countedAmount, $denominations, $data, $actor): CashSession {
            $now = CarbonImmutable::now();

            $session->update([
                'closed_by' => $actor->getKey(),
                'closed_at' => $now,
                'close_mode' => $business->settings?->cash_session_blind_close
                    ? CashSession::CLOSE_BLIND
                    : CashSession::CLOSE_STANDARD,
                'counted_closing' => (string) $countedAmount->toScale(4),
                'variance_reason' => $data['variance_reason'] ?? null,
                'close_denominations' => $denominations,
                'status' => CashSession::STATUS_PENDING_REVIEW,
            ]);

            $session = $session->fresh();

            $expected = BigDecimal::of(app(CashSessionService::class)->expectedClosing($session));

            $session->update([
                'expected_closing' => (string) $expected->toScale(4),
                'variance' => (string) $countedAmount->minus($expected)->toScale(4),
            ]);

            AuditLogger::record('cash_session.close_submitted', $session->fresh(), [
                'session_number' => $session->session_number,
                'counted_closing' => (string) $countedAmount->toScale(4),
                'expected_closing' => (string) $expected->toScale(4),
            ], $actor, (int) $business->getKey());

            return $session->fresh();
        });
    }
}
