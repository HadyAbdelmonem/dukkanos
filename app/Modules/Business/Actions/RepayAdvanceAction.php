<?php

declare(strict_types=1);

namespace App\Modules\Business\Actions;

use App\Actions\Action;
use App\Modules\Accounting\Services\MatrixPostingService;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\CashAccountMovement;
use App\Modules\Business\Models\EmployeeAdvance;
use App\Modules\Business\Models\EmployeeAdvanceInstallment;
use App\Modules\Business\Models\EmployeeAdvanceRepayment;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Repays an advance in cash (F9.7, E9.12). Manual cash only —
 * payroll deduction is deferred. The journal (Dr cashbox / Cr
 * employee receivables 1422, matrix `employee_advance_repaid`)
 * and the cash movement IN land in the same transaction as
 * the repayment row. The repayment fills installments
 * oldest-first, tracking partial payment per installment via
 * `paid_amount`; the advance flips to `repaid` when its
 * balance reaches zero. The amount can never exceed the
 * advance's remaining balance.
 *
 * @param array{
 *   cash_account_id: int,
 *   amount: string,
 *   repaid_at: string,
 *   notes?: string|null
 * } $data
 */
final class RepayAdvanceAction extends Action
{
    protected function handle(mixed ...$args): EmployeeAdvanceRepayment
    {
        /** @var Business $business */
        /** @var EmployeeAdvance $advance */
        /** @var array{cash_account_id: int, amount: string, repaid_at: string, notes?: string|null} $data */
        /** @var User $actor */
        [$business, $advance, $data, $actor] = $args;

        $businessId = (int) $business->getKey();
        $today = CarbonImmutable::now($business->timezone)->toDateString();

        if ((int) $advance->business_id !== $businessId) {
            throw ValidationException::withMessages([
                'advance_id' => trans('custody.advance_not_found'),
            ]);
        }

        if ($advance->status === EmployeeAdvance::STATUS_REPAID) {
            throw ValidationException::withMessages([
                'advance_id' => trans('custody.advance_already_repaid'),
            ]);
        }

        $amount = BigDecimal::of((string) $data['amount']);

        if ($amount->isLessThanOrEqualTo(BigDecimal::zero())) {
            throw ValidationException::withMessages([
                'amount' => trans('custody.amount_positive'),
            ]);
        }

        $remaining = BigDecimal::of($advance->remainingAmount());

        if ($amount->isGreaterThan($remaining)) {
            throw ValidationException::withMessages([
                'amount' => trans('custody.repay_exceeds_remaining'),
            ]);
        }

        if ((string) $data['repaid_at'] > $today) {
            throw ValidationException::withMessages([
                'repaid_at' => trans('custody.date_not_future'),
            ]);
        }

        if ((string) $data['repaid_at'] < $advance->issued_date->toDateString()) {
            throw ValidationException::withMessages([
                'repaid_at' => trans('custody.repaid_before_issued'),
            ]);
        }

        $account = CashAccount::query()
            ->where('business_id', $businessId)
            ->where('id', (int) $data['cash_account_id'])
            ->first();

        if ($account === null) {
            throw ValidationException::withMessages([
                'cash_account_id' => trans('custody.account_not_found'),
            ]);
        }

        if ($account->type !== CashAccount::TYPE_CASHBOX) {
            throw ValidationException::withMessages([
                'cash_account_id' => trans('custody.advance_cashbox_only'),
            ]);
        }

        if ($account->status !== CashAccount::STATUS_ACTIVE) {
            throw ValidationException::withMessages([
                'cash_account_id' => trans('custody.account_not_active'),
            ]);
        }

        if ((string) $account->currency !== (string) $business->base_currency) {
            throw ValidationException::withMessages([
                'cash_account_id' => trans('custody.account_currency_mismatch'),
            ]);
        }

        $at = CarbonImmutable::parse((string) $data['repaid_at']);

        // The repayment row first, so the journal can point at
        // it (the F9.5 cheque pattern) — the record IS the
        // posting.
        $repayment = EmployeeAdvanceRepayment::query()->create([
            'business_id' => $businessId,
            'advance_id' => $advance->getKey(),
            'cash_account_id' => $account->getKey(),
            'amount' => (string) $amount->toScale(4),
            'repaid_at' => $data['repaid_at'],
            'notes' => $data['notes'] ?? null,
        ]);

        $journal = app(MatrixPostingService::class)->post(
            $business, 'employee_advance_repaid', 'cash', null,
            (string) $amount->toScale(4), (string) $account->currency, '1', $at,
            'advance_repayment', (int) $repayment->getKey(), (string) $advance->document_number, $actor, $account->branch_id,
        );

        $repayment->update(['journal_entry_id' => $journal->getKey()]);

        app(RecordCashMovementAction::class)(
            $business, $account, CashAccountMovement::DIRECTION_IN,
            (string) $amount->toScale(4), (string) $account->currency, 'employee_advance_repayment',
            'employee_advance', (int) $advance->getKey(),
            (string) $advance->document_number,
            ['counterparty_id' => (int) $advance->employee_id, 'counterparty_type' => 'user', 'transaction_at' => $at],
            $actor,
        );

        // Fill installments oldest-first, tracking partial
        // payment; an installment is paid when paid_amount
        // reaches its amount.
        $left = $amount;

        /** @var list<EmployeeAdvanceInstallment> $installments */
        $installments = EmployeeAdvanceInstallment::query()
            ->where('advance_id', $advance->getKey())
            ->where('status', EmployeeAdvanceInstallment::STATUS_PENDING)
            ->orderBy('due_date')
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->all();

        foreach ($installments as $installment) {
            if ($left->isLessThanOrEqualTo(BigDecimal::zero())) {
                break;
            }

            $due = BigDecimal::of((string) $installment->amount)
                ->minus(BigDecimal::of((string) $installment->paid_amount));
            $fill = $left->isLessThan($due) ? $left : $due;

            $paid = BigDecimal::of((string) $installment->paid_amount)->plus($fill);

            $installment->update([
                'paid_amount' => $paid->toScale(4)->__toString(),
                'status' => $paid->isEqualTo(BigDecimal::of((string) $installment->amount))
                    ? EmployeeAdvanceInstallment::STATUS_PAID
                    : EmployeeAdvanceInstallment::STATUS_PENDING,
                'paid_at' => $paid->isEqualTo(BigDecimal::of((string) $installment->amount)) ? $data['repaid_at'] : $installment->paid_at,
            ]);

            $left = $left->minus($fill);
        }

        $advance->update([
            'repaid_amount' => BigDecimal::of((string) $advance->repaid_amount)
                ->plus($amount)->toScale(4)->__toString(),
        ]);

        $advance->refresh();

        if (BigDecimal::of($advance->remainingAmount())->isZero()) {
            $advance->update(['status' => EmployeeAdvance::STATUS_REPAID]);
        } elseif ($advance->status === EmployeeAdvance::STATUS_OPEN) {
            $advance->update(['status' => EmployeeAdvance::STATUS_PARTIALLY_REPAID]);
        }

        AuditLogger::record('advance.repaid', $repayment, [
            'advance_id' => $advance->getKey(),
            'amount' => (string) $amount->toScale(4),
        ], $actor, $businessId);

        return $repayment->fresh();
    }
}
