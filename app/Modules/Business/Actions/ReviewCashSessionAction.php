<?php

declare(strict_types=1);

namespace App\Modules\Business\Actions;

use App\Actions\Action;
use App\Modules\Accounting\Services\MatrixPostingService;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessSettings;
use App\Modules\Business\Models\CashAccountMovement;
use App\Modules\Business\Models\CashSession;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Reviews a submitted session close (F9.2, E9.2). The reviewer
 * must differ from the user who submitted the close — a cashier
 * cannot approve their own variance.
 *
 * Approve posts the adjustment, the F5.9 shape: an
 * `approved_adjustment` movement on the account + a balanced
 * journal, then locks the session. The routing follows the
 * business shortage policy (Roadmap line 87): an overage always
 * posts Dr cash / Cr 5410; a shortage posts Dr 5410 / Cr cash
 * when the policy is business loss, or Dr employee receivables /
 * Cr cash when the policy charges the employee — the approval
 * and its reason are the documented investigation and authorized
 * approval, and the employee's statement and settlement live in
 * F9.7. A zero variance approves with no movement and no journal.
 *
 * Reject returns the session to open with the reason, clearing
 * the submitted count so the cashier recounts.
 */
final class ReviewCashSessionAction extends Action
{
    protected function handle(mixed ...$args): CashSession
    {
        /** @var Business $business */
        /** @var CashSession $session */
        /** @var string $decision */
        /** @var string|null $reason */
        /** @var User $actor */
        [$business, $session, $decision, $reason, $actor] = $args;

        if ((int) $session->business_id !== (int) $business->getKey()) {
            throw ValidationException::withMessages([
                'session' => trans('cash_sessions.session_foreign'),
            ]);
        }

        if (! $session->isPendingReview()) {
            throw ValidationException::withMessages([
                'status' => trans('cash_sessions.session_not_pending'),
            ]);
        }

        if (! in_array($decision, ['approve', 'reject'], true)) {
            throw ValidationException::withMessages([
                'decision' => trans('cash_sessions.review_decision_invalid'),
            ]);
        }

        if ((int) $session->closed_by === (int) $actor->getKey()) {
            throw ValidationException::withMessages([
                'reviewer' => trans('cash_sessions.cannot_review_own'),
            ]);
        }

        $variance = BigDecimal::of((string) $session->variance);

        if ($decision === 'reject' && ($reason === null || trim($reason) === '')) {
            throw ValidationException::withMessages([
                'reason' => trans('cash_sessions.review_reason_required'),
            ]);
        }

        if ($decision === 'approve' && ! $variance->isZero() && ($reason === null || trim($reason) === '')) {
            throw ValidationException::withMessages([
                'reason' => trans('cash_sessions.review_reason_required'),
            ]);
        }

        return DB::transaction(function () use ($business, $session, $decision, $reason, $actor, $variance): CashSession {
            $now = CarbonImmutable::now();

            if ($decision === 'reject') {
                $session->update([
                    'closed_by' => null,
                    'closed_at' => null,
                    'close_mode' => null,
                    'counted_closing' => null,
                    'close_denominations' => null,
                    'expected_closing' => null,
                    'variance' => null,
                    'reviewed_by' => $actor->getKey(),
                    'reviewed_at' => $now,
                    'review_reason' => $reason,
                    'status' => CashSession::STATUS_OPEN,
                ]);

                AuditLogger::record('cash_session.close_rejected', $session->fresh(), [
                    'session_number' => $session->session_number,
                    'reason' => $reason,
                ], $actor, (int) $business->getKey());

                return $session->fresh();
            }

            $account = $session->account()->lockForUpdate()->firstOrFail();

            $movementId = null;
            $journalId = null;

            if (! $variance->isZero()) {
                $absolute = (string) $variance->abs()->toScale(4);

                if ($variance->isNegative()) {
                    // A shortage: the counted closing is below the
                    // expected — the cash leaves the ledger.
                    $movementName = $business->settings?->shortage_policy === BusinessSettings::SHORTAGE_EMPLOYEE_RECEIVABLE
                        ? 'cash_session_shortage_employee'
                        : 'cash_session_shortage';

                    $journal = app(MatrixPostingService::class)->post(
                        $business, $movementName, 'cash', null,
                        $absolute, $account->currency, '1', $now,
                        'cash_session', $session->getKey(),
                        $session->session_number, $actor, $account->branch_id,
                    );

                    $movement = app(RecordCashMovementAction::class)(
                        $business, $account, CashAccountMovement::DIRECTION_OUT,
                        $absolute, $account->currency, 'approved_adjustment',
                        'cash_session', $session->getKey(),
                        $session->session_number, [], $actor,
                    );

                    $movementId = $movement->getKey();
                    $journalId = $journal->getKey();
                } else {
                    // An overage: Dr the cashbox / Cr 5410.
                    $journal = app(MatrixPostingService::class)->post(
                        $business, 'cash_session_overage', 'cash', null,
                        $absolute, $account->currency, '1', $now,
                        'cash_session', $session->getKey(),
                        $session->session_number, $actor, $account->branch_id,
                    );

                    $movement = app(RecordCashMovementAction::class)(
                        $business, $account, CashAccountMovement::DIRECTION_IN,
                        $absolute, $account->currency, 'approved_adjustment',
                        'cash_session', $session->getKey(),
                        $session->session_number, [], $actor,
                    );

                    $movementId = $movement->getKey();
                    $journalId = $journal->getKey();
                }
            }

            $session->update([
                'reviewed_by' => $actor->getKey(),
                'reviewed_at' => $now,
                'review_reason' => $reason,
                'adjustment_movement_id' => $movementId,
                'adjustment_journal_entry_id' => $journalId,
                'status' => CashSession::STATUS_LOCKED,
            ]);

            AuditLogger::record('cash_session.close_approved', $session->fresh(), [
                'session_number' => $session->session_number,
                'variance' => (string) $variance->toScale(4),
                'shortage_policy' => $business->settings()->value('shortage_policy') ?? BusinessSettings::SHORTAGE_BUSINESS_LOSS,
                'reason' => $reason,
            ], $actor, (int) $business->getKey());

            return $session->fresh();
        });
    }
}
