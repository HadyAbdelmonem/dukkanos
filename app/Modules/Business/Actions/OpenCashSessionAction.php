<?php

declare(strict_types=1);

namespace App\Modules\Business\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\CashAccountMovement;
use App\Modules\Business\Models\CashSession;
use App\Modules\Business\Services\CashSessionService;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;
use App\Shared\Sequences\DocumentNumberService;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Opens a physical cash session (F9.2, E9.1) on one cashbox.
 * One open session per account; sessions never open on
 * InstaPay, Vodafone Cash, bank or card-clearing accounts.
 *
 * The float is the cashier's physical count at open. The ledger
 * balance at open is recorded alongside it, so a mismatch with
 * the previous shift is visible as the opening variance — it is
 * never journaled at open.
 *
 * @param  array{float_amount: string, denominations?: array<string, int>|null, opening_note?: string|null}  $data
 */
final class OpenCashSessionAction extends Action
{
    protected function handle(mixed ...$args): CashSession
    {
        /** @var Business $business */
        /** @var CashAccount $account */
        /** @var array{float_amount: string, denominations?: array<string, int>|null, opening_note?: string|null} $data */
        /** @var User $actor */
        [$business, $account, $data, $actor] = $args;

        if ((int) $account->business_id !== (int) $business->getKey()) {
            throw ValidationException::withMessages([
                'cash_account_id' => trans('cash_account_movements.account_foreign'),
            ]);
        }

        if ($account->type !== CashAccount::TYPE_CASHBOX) {
            throw ValidationException::withMessages([
                'cash_account_id' => trans('cash_sessions.account_not_cashbox'),
            ]);
        }

        if ($account->status !== CashAccount::STATUS_ACTIVE) {
            throw ValidationException::withMessages([
                'cash_account_id' => trans('cash_account_movements.account_not_active'),
            ]);
        }

        $open = CashSession::query()
            ->where('cash_account_id', $account->getKey())
            ->whereIn('status', [CashSession::STATUS_OPEN, CashSession::STATUS_PENDING_REVIEW])
            ->exists();

        if ($open) {
            throw ValidationException::withMessages([
                'cash_account_id' => trans('cash_sessions.session_already_open'),
            ]);
        }

        $float = BigDecimal::of($data['float_amount']);

        if ($float->isNegative()) {
            throw ValidationException::withMessages([
                'float_amount' => trans('cash_sessions.float_negative'),
            ]);
        }

        $denominations = $data['denominations'] ?? null;

        if ($denominations !== null) {
            if (! CashSessionService::validDenominations($denominations)) {
                throw ValidationException::withMessages([
                    'denominations' => trans('cash_sessions.denominations_invalid'),
                ]);
            }

            $denominated = BigDecimal::of(app(CashSessionService::class)->denominationsTotal($denominations));

            if ($denominated->compareTo($float) !== 0) {
                throw ValidationException::withMessages([
                    'denominations' => trans('cash_sessions.denominations_mismatch'),
                ]);
            }
        }

        $openingBalance = CashAccountMovement::balanceFor($account);

        if ($float->compareTo(BigDecimal::of($openingBalance)) !== 0) {
            // The drawer physically holds a different amount than
            // the ledger says. The session must not absorb that
            // pre-existing discrepancy — the account is reconciled
            // (F5.9) first, with its own audit trail, and only then
            // does a new session open.
            throw ValidationException::withMessages([
                'float_amount' => trans('cash_sessions.float_mismatch', ['balance' => $openingBalance]),
            ]);
        }

        return DB::transaction(function () use ($business, $account, $actor, $float, $denominations, $openingBalance, $data): CashSession {
            $session = CashSession::create([
                'business_id' => $business->getKey(),
                'branch_id' => $account->branch_id,
                'cash_account_id' => $account->getKey(),
                'session_number' => app(DocumentNumberService::class)->next(
                    (int) $business->getKey(), $account->branch_id, 'cash_session', 'SES-'
                ),
                'opened_by' => $actor->getKey(),
                'current_holder_id' => $actor->getKey(),
                'opened_at' => CarbonImmutable::now(),
                'float_amount' => (string) $float->toScale(4),
                'opening_note' => $data['opening_note'] ?? null,
                'open_denominations' => $denominations,
                'opening_balance' => $openingBalance,
                'status' => CashSession::STATUS_OPEN,
            ]);

            AuditLogger::record('cash_session.opened', $session, [
                'cash_account_id' => $account->getKey(),
                'session_number' => $session->session_number,
                'float_amount' => $session->float_amount,
                'opening_balance' => $openingBalance,
            ], $actor, (int) $business->getKey());

            return $session;
        });
    }
}
