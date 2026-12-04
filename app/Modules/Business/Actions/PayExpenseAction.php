<?php

declare(strict_types=1);

namespace App\Modules\Business\Actions;

use App\Actions\Action;
use App\Modules\Accounting\Services\MatrixPostingService;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\CashAccountMovement;
use App\Modules\Business\Models\Expense;
use App\Modules\Identity\Models\User;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Payments\Services\PaymentPostingService;
use App\Shared\Audit\AuditLogger;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Pays an expense (F9.3, E9.5) from ONE explicit account: the
 * movement (`expense_payout`) and the matrix journal
 * (`expense_payment`: Dr expense_payables / Cr the paying
 * account) post in one transaction, so the cash outflow and the
 * payable settlement can never disagree. The amount is capped
 * at the remaining balance — a payment can never duplicate the
 * outflow or overpay the expense. The expense's status is
 * re-derived from the ledger after the movement lands.
 *
 * @param  array{cash_account_id: int, amount: string}  $data
 */
final class PayExpenseAction extends Action
{
    /** Matrix methods an expense may be paid from (the same set as the bare `expense` rows). */
    public const PAYABLE_METHODS = ['cash', 'bank', 'instapay', 'wallet'];

    /**
     * The account-level guards, shared with CreateExpenseAction's
     * pay-now path so the two can never disagree: active, owned
     * by the business, same currency as the expense, and a method
     * the `expense_payment` matrix rows cover.
     */
    public static function assertPayableAccount(CashAccount $account, string $currency): void
    {
        if ($account->status !== CashAccount::STATUS_ACTIVE) {
            throw ValidationException::withMessages([
                'cash_account_id' => trans('expenses.pay_account_not_active'),
            ]);
        }

        if ($account->currency !== $currency) {
            throw ValidationException::withMessages([
                'cash_account_id' => trans('expenses.pay_account_currency'),
            ]);
        }

        $method = PaymentPostingService::methodKeyFor($account);

        if (! in_array($method, self::PAYABLE_METHODS, true)) {
            throw ValidationException::withMessages([
                'cash_account_id' => trans('expenses.pay_account_method'),
            ]);
        }
    }

    protected function handle(mixed ...$args): Expense
    {
        /** @var Business $business */
        /** @var Expense $expense */
        /** @var array{cash_account_id: int, amount: string} $data */
        /** @var User $actor */
        [$business, $expense, $data, $actor] = $args;

        if ((int) $expense->business_id !== (int) $business->getKey()) {
            throw ValidationException::withMessages([
                'expense' => trans('expenses.expense_foreign'),
            ]);
        }

        if ($expense->isCancelled()) {
            throw ValidationException::withMessages([
                'status' => trans('expenses.expense_cancelled'),
            ]);
        }

        if ($expense->isPaid()) {
            throw ValidationException::withMessages([
                'status' => trans('expenses.expense_already_paid'),
            ]);
        }

        $amount = BigDecimal::of((string) $data['amount']);
        $remaining = BigDecimal::of($expense->remainingAmount());

        if (! $amount->isPositive() || $amount->isGreaterThan($remaining)) {
            throw ValidationException::withMessages([
                'amount' => trans('expenses.pay_amount_invalid'),
            ]);
        }

        $account = CashAccount::query()
            ->where('business_id', $business->getKey())
            ->where('id', (int) $data['cash_account_id'])
            ->first();

        if ($account === null) {
            throw ValidationException::withMessages([
                'cash_account_id' => trans('expenses.pay_account_foreign'),
            ]);
        }

        self::assertPayableAccount($account, $expense->currency);

        return DB::transaction(function () use ($business, $expense, $amount, $account, $actor): Expense {
            $now = CarbonImmutable::now();

            $movement = app(RecordCashMovementAction::class)(
                $business, $account, CashAccountMovement::DIRECTION_OUT,
                (string) $amount->toScale(4), $account->currency, 'expense_payout',
                'expense', $expense->getKey(), $expense->expense_number,
                [
                    'counterparty_id' => $expense->supplier_id,
                    'counterparty_type' => $expense->supplier_id !== null ? Supplier::class : null,
                    'transaction_at' => $now,
                ], $actor,
            );

            app(MatrixPostingService::class)->post(
                $business, 'expense_payment', PaymentPostingService::methodKeyFor($account), null,
                (string) $amount->toScale(4), $account->currency, '1', $now,
                'expense_payment', $movement->getKey(),
                $expense->expense_number, $actor, $account->branch_id,
            );

            $fresh = $expense->fresh();
            $paid = $fresh->paidAmount();

            $fresh->update(['status' => $fresh->statusFor($paid)]);

            AuditLogger::record('expenses.paid', $fresh->fresh(), [
                'expense_number' => $expense->expense_number,
                'amount' => (string) $amount->toScale(4),
                'cash_account_id' => $account->getKey(),
                'movement_number' => $movement->movement_number,
                'paid_total' => $paid,
            ], $actor, (int) $business->getKey());

            return $fresh->fresh();
        });
    }
}
