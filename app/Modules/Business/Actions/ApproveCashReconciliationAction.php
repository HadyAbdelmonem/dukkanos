<?php

declare(strict_types=1);

namespace App\Modules\Business\Actions;

use App\Actions\Action;
use App\Modules\Accounting\Services\MatrixPostingService;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\CashAccountMovement;
use App\Modules\Business\Models\CashReconciliation;
use App\Modules\Identity\Models\User;
use App\Modules\Payments\Services\PaymentPostingService;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Approves a cash reconciliation (F5.9,
 * E5.17). A non-zero variance posts the
 * adjustment: a movement of type
 * `approved_adjustment` on the account
 * (in for an overage, out for a shortage)
 * + a balanced journal through the
 * reconciliation matrix rows. A zero
 * variance completes with no movement and
 * no journal. The reconciliation row + the
 * adjustment movement + the journal + the
 * audit log are the approved auditable
 * adjustment document.
 */
final class ApproveCashReconciliationAction extends Action
{
    protected function handle(mixed ...$args): CashReconciliation
    {
        /** @var Business $business */
        /** @var CashReconciliation $reconciliation */
        /** @var User $actor */
        [$business, $reconciliation, $actor] = $args;

        if ((int) $reconciliation->business_id !== (int) $business->getKey()) {
            throw ValidationException::withMessages([
                'reconciliation' => trans('statements.reconciliation_foreign'),
            ]);
        }

        if ($reconciliation->status !== CashReconciliation::STATUS_DRAFT) {
            throw ValidationException::withMessages([
                'status' => trans('statements.reconciliation_not_draft'),
            ]);
        }

        return DB::transaction(function () use ($business, $reconciliation, $actor): CashReconciliation {
            // A stale reconciliation is refused: if new movements
            // arrived after creation, the expected closing no longer
            // matches the ledger, and the adjustment would land on
            // the wrong balance. Re-create the reconciliation.
            $account = CashAccount::query()->lockForUpdate()->findOrFail($reconciliation->cash_account_id);

            if (BigDecimal::of(CashAccountMovement::balanceFor($account))->compareTo(BigDecimal::of($reconciliation->expected_closing)) !== 0) {
                throw ValidationException::withMessages([
                    'status' => trans('statements.reconciliation_stale'),
                ]);
            }

            $variance = BigDecimal::of($reconciliation->variance);

            if (! $variance->isZero()) {
                $method = PaymentPostingService::methodKeyFor($account);
                $now = CarbonImmutable::now();
                $absolute = (string) $variance->abs()->toScale(4);

                if ($variance->isNegative()) {
                    // A shortage: the counted closing is below the
                    // ledger — Dr 5410 / Cr the account.
                    app(MatrixPostingService::class)->post(
                        $business, 'reconciliation_shortage', $method, null,
                        $absolute, $account->currency, '1', $now,
                        'cash_reconciliation', $reconciliation->getKey(),
                        "REC-{$reconciliation->getKey()}", $actor, $account->branch_id,
                    );

                    app(RecordCashMovementAction::class)(
                        $business, $account, CashAccountMovement::DIRECTION_OUT,
                        $absolute, $account->currency, 'approved_adjustment',
                        'cash_reconciliation', $reconciliation->getKey(), "REC-{$reconciliation->getKey()}",
                        [], $actor,
                    );
                } else {
                    // An overage: Dr the account / Cr 5410.
                    app(MatrixPostingService::class)->post(
                        $business, 'reconciliation_overage', $method, null,
                        $absolute, $account->currency, '1', $now,
                        'cash_reconciliation', $reconciliation->getKey(),
                        "REC-{$reconciliation->getKey()}", $actor, $account->branch_id,
                    );

                    app(RecordCashMovementAction::class)(
                        $business, $account, CashAccountMovement::DIRECTION_IN,
                        $absolute, $account->currency, 'approved_adjustment',
                        'cash_reconciliation', $reconciliation->getKey(), "REC-{$reconciliation->getKey()}",
                        [], $actor,
                    );
                }
            }

            $reconciliation->update([
                'status' => CashReconciliation::STATUS_COMPLETED,
                'approved_by' => $actor->getKey(),
            ]);

            return $reconciliation->fresh();
        });
    }
}
