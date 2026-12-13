<?php

declare(strict_types=1);

namespace App\Modules\Business\Actions;

use App\Actions\Action;
use App\Modules\Accounting\Services\MatrixPostingService;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\CashAccountMovement;
use App\Modules\Business\Models\EmployeeAdvance;
use App\Modules\Business\Models\EmployeeAdvanceInstallment;
use App\Modules\Business\Services\EmployeeLedgerService;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;
use App\Shared\Sequences\DocumentNumberService;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Issues an advance to an employee (F9.7, E9.12). Cashbox
 * ONLY — the matrix `employee_advance` row is cash-only, so a
 * bank account is refused. The record IS the posting: the
 * journal (Dr employee receivables 1422 / Cr cashbox) and the
 * cash movement OUT land in the same transaction as the row.
 * The repayment schedule is stored as installments whose
 * amounts sum exactly to the advance; payroll deduction is
 * deferred (there is no payroll module yet), so repayment is
 * manual cash only.
 *
 * @param array{
 *   employee_id: int,
 *   cash_account_id: int,
 *   amount: string,
 *   issued_date: string,
 *   installments: list<array{due_date: string, amount: string}>,
 *   notes?: string|null
 * } $data
 */
final class IssueAdvanceAction extends Action
{
    public function __construct(
        private readonly EmployeeLedgerService $ledger,
    ) {}

    protected function handle(mixed ...$args): EmployeeAdvance
    {
        /** @var Business $business */
        /** @var array{employee_id: int, cash_account_id: int, amount: string, issued_date: string, installments: list<array{due_date: string, amount: string}>, notes?: string|null} $data */
        /** @var User $actor */
        [$business, $data, $actor] = $args;

        $businessId = (int) $business->getKey();
        $today = CarbonImmutable::now($business->timezone)->toDateString();

        $employee = User::query()->where('id', (int) $data['employee_id'])->first();

        if ($employee === null) {
            throw ValidationException::withMessages([
                'employee_id' => trans('custody.employee_not_found'),
            ]);
        }

        if (! BusinessMember::query()->where('business_id', $businessId)->where('user_id', $employee->getKey())->where('status', BusinessMember::STATUS_ACTIVE)->exists()) {
            throw ValidationException::withMessages([
                'employee_id' => trans('custody.employee_not_member'),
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

        $amount = BigDecimal::of((string) $data['amount']);

        if ($amount->isLessThanOrEqualTo(BigDecimal::zero())) {
            throw ValidationException::withMessages([
                'amount' => trans('custody.amount_positive'),
            ]);
        }

        $limit = $business->settings?->employee_advance_limit;

        if ($limit !== null) {
            $balance = BigDecimal::of($this->ledger->advanceBalance($business, $employee));

            if ($balance->plus($amount)->isGreaterThan(BigDecimal::of((string) $limit))) {
                throw ValidationException::withMessages([
                    'amount' => trans('custody.advance_limit_exceeded'),
                ]);
            }
        }

        if ((string) $data['issued_date'] > $today) {
            throw ValidationException::withMessages([
                'issued_date' => trans('custody.date_not_future'),
            ]);
        }

        $installments = $data['installments'];

        if ($installments === []) {
            throw ValidationException::withMessages([
                'installments' => trans('custody.installments_required'),
            ]);
        }

        $scheduleTotal = BigDecimal::zero();

        foreach ($installments as $installment) {
            $part = BigDecimal::of((string) $installment['amount']);

            if ($part->isLessThanOrEqualTo(BigDecimal::zero())) {
                throw ValidationException::withMessages([
                    'installments' => trans('custody.amount_positive'),
                ]);
            }

            if ((string) $installment['due_date'] < (string) $data['issued_date']) {
                throw ValidationException::withMessages([
                    'installments' => trans('custody.installment_before_issue'),
                ]);
            }

            $scheduleTotal = $scheduleTotal->plus($part);
        }

        if (! $scheduleTotal->isEqualTo($amount)) {
            throw ValidationException::withMessages([
                'installments' => trans('custody.installments_must_sum'),
            ]);
        }

        $documentNumber = app(DocumentNumberService::class)->next($businessId, null, 'employee_advance', 'ADV-', 4);
        $at = CarbonImmutable::parse((string) $data['issued_date']);

        // The advance row first, so the journal can point at it
        // (the F9.5 cheque pattern) — the record IS the posting.
        $advance = EmployeeAdvance::query()->create([
            'business_id' => $businessId,
            'employee_id' => $employee->getKey(),
            'cash_account_id' => $account->getKey(),
            'document_number' => $documentNumber,
            'amount' => (string) $amount->toScale(4),
            'issued_date' => $data['issued_date'],
            'status' => EmployeeAdvance::STATUS_OPEN,
            'repaid_amount' => '0.0000',
            'created_by' => $actor->getKey(),
            'notes' => $data['notes'] ?? null,
        ]);

        $journal = app(MatrixPostingService::class)->post(
            $business, 'employee_advance', 'cash', null,
            (string) $amount->toScale(4), (string) $account->currency, '1', $at,
            'employee_advance', (int) $advance->getKey(), $documentNumber, $actor, $account->branch_id,
        );

        $advance->update(['issue_journal_entry_id' => $journal->getKey()]);

        foreach ($installments as $installment) {
            EmployeeAdvanceInstallment::query()->create([
                'business_id' => $businessId,
                'advance_id' => $advance->getKey(),
                'due_date' => (string) $installment['due_date'],
                'amount' => (string) BigDecimal::of((string) $installment['amount'])->toScale(4),
                'paid_amount' => '0.0000',
                'status' => EmployeeAdvanceInstallment::STATUS_PENDING,
            ]);
        }

        app(RecordCashMovementAction::class)(
            $business, $account, CashAccountMovement::DIRECTION_OUT,
            (string) $amount->toScale(4), (string) $account->currency, 'employee_advance_issue',
            'employee_advance', (int) $advance->getKey(),
            $documentNumber,
            ['counterparty_id' => (int) $employee->getKey(), 'counterparty_type' => 'user', 'transaction_at' => $at],
            $actor,
        );

        AuditLogger::record('advance.issued', $advance, [
            'employee_id' => $employee->getKey(),
            'amount' => (string) $amount->toScale(4),
        ], $actor, $businessId);

        return $advance;
    }
}
