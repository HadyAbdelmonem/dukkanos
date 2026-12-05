<?php

declare(strict_types=1);

namespace App\Modules\Business\Actions;

use App\Actions\Action;
use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Services\PostingService;
use App\Modules\Accounting\Support\AccountMappingResolver;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\Expense;
use App\Modules\Identity\Models\User;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Projects\Services\ProjectLinkGuard;
use App\Shared\Audit\AuditLogger;
use App\Shared\Sequences\DocumentNumberService;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creates an expense (F9.3, E9.5) — and recognises it at once.
 * The accrual journal posts in the same transaction as the row
 * (Dr category / Cr expense_payables 2120), so an expense is
 * never a bare cash-out and never an unposted promise. With
 * `pay_now` the payment settles in the same transaction too
 * (the F8.2 checkout shape: two journals, one transaction).
 *
 * The category is the GL account itself: the accrual debits the
 * expense-type account the user picked, so no parallel taxonomy
 * can disagree with the GL. Tax is a manual amount from the
 * receipt (0 ≤ tax < total): when tax > 0 the accrual splits Dr
 * category (net) + Dr vat_input (1510).
 *
 * @param array{
 *   gl_account_id: int,
 *   branch_id?: int|null,
 *   supplier_id?: int|null,
 *   project_id?: int|null,
 *   total_amount: string,
 *   tax_amount?: string,
 *   incurred_at: string,
 *   notes?: string|null,
 *   recurring_expense_id?: int|null,
 *   occurrence_date?: string|null,
 *   pay_now?: array{cash_account_id: int, amount: string}|null
 * } $data
 */
final class CreateExpenseAction extends Action
{
    protected function handle(mixed ...$args): Expense
    {
        /** @var Business $business */
        /** @var array{gl_account_id: int, branch_id?: int|null, supplier_id?: int|null, project_id?: int|null, total_amount: string, tax_amount?: string, incurred_at: string, notes?: string|null, recurring_expense_id?: int|null, occurrence_date?: string|null, pay_now?: array{cash_account_id: int, amount: string}|null} $data */
        /** @var User $actor */
        [$business, $data, $actor] = $args;

        $businessId = (int) $business->getKey();

        $category = ChartOfAccount::query()
            ->where('business_id', $businessId)
            ->where('id', (int) $data['gl_account_id'])
            ->first();

        if ($category === null || $category->account_type !== ChartOfAccount::TYPE_EXPENSE || ! $category->is_active) {
            throw ValidationException::withMessages([
                'gl_account_id' => trans('expenses.category_invalid'),
            ]);
        }

        $branchId = $data['branch_id'] ?? null;

        if ($branchId !== null && ! $business->branches()->where('id', (int) $branchId)->exists()) {
            throw ValidationException::withMessages([
                'branch_id' => trans('expenses.branch_foreign'),
            ]);
        }

        $supplierId = $data['supplier_id'] ?? null;

        if ($supplierId !== null && ! Supplier::query()->where('business_id', $businessId)->where('id', (int) $supplierId)->exists()) {
            throw ValidationException::withMessages([
                'supplier_id' => trans('expenses.supplier_foreign'),
            ]);
        }

        $total = BigDecimal::of((string) $data['total_amount']);
        $tax = BigDecimal::of((string) ($data['tax_amount'] ?? '0.0000'));

        if (! $total->isPositive()) {
            throw ValidationException::withMessages([
                'total_amount' => trans('expenses.amount_positive'),
            ]);
        }

        if ($tax->isNegative() || $tax->isGreaterThanOrEqualTo($total)) {
            throw ValidationException::withMessages([
                'tax_amount' => trans('expenses.tax_invalid'),
            ]);
        }

        $incurredAt = CarbonImmutable::parse((string) $data['incurred_at'])->startOfDay();

        // Date-string comparison against the business-local day:
        // the incurred date is a calendar date, so a timezone
        // offset must never make a today expense look future.
        if ($incurredAt->toDateString() > CarbonImmutable::now($business->timezone)->toDateString()) {
            throw ValidationException::withMessages([
                'incurred_at' => trans('expenses.incurred_future'),
            ]);
        }

        $payNow = $data['pay_now'] ?? null;
        $payAccount = null;

        if ($payNow !== null) {
            $payAmount = BigDecimal::of((string) $payNow['amount']);

            if (! $payAmount->isPositive() || $payAmount->isGreaterThan($total)) {
                throw ValidationException::withMessages([
                    'pay_now.amount' => trans('expenses.pay_amount_invalid'),
                ]);
            }

            $payAccount = CashAccount::query()
                ->where('business_id', $businessId)
                ->where('id', (int) $payNow['cash_account_id'])
                ->first();

            if ($payAccount === null) {
                throw ValidationException::withMessages([
                    'pay_now.cash_account_id' => trans('expenses.pay_account_foreign'),
                ]);
            }

            PayExpenseAction::assertPayableAccount($payAccount, $business->base_currency);
        }

        // F15.2: an optional project link, guarded (D2) — only
        // an active project of this business accepts new links.
        $projectId = app(ProjectLinkGuard::class)
            ->resolveForLink($business, ($data['project_id'] ?? null) !== null ? (int) $data['project_id'] : null);

        return DB::transaction(function () use ($business, $businessId, $category, $branchId, $supplierId, $projectId, $total, $tax, $incurredAt, $data, $payNow, $payAccount, $actor): Expense {
            $expense = Expense::create([
                'business_id' => $businessId,
                'branch_id' => $branchId,
                'gl_account_id' => $category->getKey(),
                'supplier_id' => $supplierId,
                'project_id' => $projectId,
                'recurring_expense_id' => $data['recurring_expense_id'] ?? null,
                'expense_number' => app(DocumentNumberService::class)->next($businessId, null, 'expense', 'EXP-'),
                'incurred_at' => $incurredAt->toDateString(),
                'occurrence_date' => $data['occurrence_date'] ?? null,
                'total_amount' => (string) $total->toScale(4),
                'tax_amount' => (string) $tax->toScale(4),
                'currency' => $business->base_currency,
                'status' => Expense::STATUS_UNPAID,
                'notes' => $data['notes'] ?? null,
                'created_by' => $actor->getKey(),
            ]);

            $journal = $this->postAccrual($business, $expense, $category, $total, $tax, $incurredAt, $actor);

            $expense->update(['accrual_journal_entry_id' => $journal->getKey()]);

            if ($payNow !== null) {
                $expense = app(PayExpenseAction::class)(
                    $business, $expense->fresh(), [
                        'cash_account_id' => (int) $payAccount->getKey(),
                        'amount' => (string) BigDecimal::of((string) $payNow['amount'])->toScale(4),
                    ], $actor,
                );
            }

            AuditLogger::record('expenses.created', $expense->fresh(), [
                'expense_number' => $expense->expense_number,
                'total_amount' => (string) $total->toScale(4),
                'tax_amount' => (string) $tax->toScale(4),
                'category_code' => $category->code,
                'paid_now' => $payNow !== null,
            ], $actor, $businessId);

            return $expense->fresh();
        });
    }

    /**
     * The accrual journal: Dr category (net) [+ Dr vat_input when
     * tax > 0] / Cr expense_payables (total). The journal dates to
     * the incurred date — the engine refuses a closed or missing
     * period, so a backdated expense cannot slip into a closed
     * period silently.
     */
    private function postAccrual(Business $business, Expense $expense, ChartOfAccount $category, BigDecimal $total, BigDecimal $tax, CarbonImmutable $at, User $actor): JournalEntry
    {
        $payables = AccountMappingResolver::accountFor($business, 'expense_payables');

        if ($payables === null) {
            throw ValidationException::withMessages([
                'gl_account_id' => trans('accounting.opening_unmapped_role', ['role' => 'expense_payables']),
            ]);
        }

        $net = $total->minus($tax);

        $lines = [
            ['gl_account_id' => (int) $category->getKey(), 'debit' => (string) $net->toScale(4), 'credit' => '0'],
        ];

        if ($tax->isPositive()) {
            $vatInput = AccountMappingResolver::accountFor($business, 'vat_input');

            if ($vatInput === null) {
                throw ValidationException::withMessages([
                    'tax_amount' => trans('accounting.opening_unmapped_role', ['role' => 'vat_input']),
                ]);
            }

            $lines[] = ['gl_account_id' => (int) $vatInput->getKey(), 'debit' => (string) $tax->toScale(4), 'credit' => '0'];
        }

        $lines[] = ['gl_account_id' => (int) $payables->getKey(), 'debit' => '0', 'credit' => (string) $total->toScale(4)];

        return app(PostingService::class)->post(
            $business,
            'expense',
            (int) $expense->getKey(),
            $expense->expense_number,
            $expense->currency,
            '1',
            $at,
            $lines,
            $expense->branch_id,
            $actor,
        );
    }
}
