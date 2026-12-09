<?php

declare(strict_types=1);

namespace App\Modules\Business\Actions;

use App\Actions\Action;
use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\RecurringExpense;
use App\Modules\Identity\Models\User;
use App\Modules\Parties\Models\Supplier;
use App\Shared\Audit\AuditLogger;
use App\Shared\Sequences\DocumentNumberService;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creates a recurring expense template (F9.3, E9.6). The
 * template IS the authorisation for its generated expenses:
 * generation creates each occurrence ACCRUED (journal posted)
 * but never moves cash. Amount and tax follow the same rules
 * as a one-off expense (amount > 0, 0 ≤ tax < amount).
 *
 * @param array{
 *   gl_account_id: int,
 *   branch_id?: int|null,
 *   supplier_id?: int|null, default_cash_account_id?: int|null,
 *   amount: string,
 *   tax_amount?: string,
 *   frequency: string,
 *   interval?: int,
 *   next_due_at: string,
 *   ends_at?: string|null,
 *   notes?: string|null
 * } $data
 */
final class CreateRecurringExpenseAction extends Action
{
    protected function handle(mixed ...$args): RecurringExpense
    {
        /** @var Business $business */
        /** @var array{gl_account_id: int, branch_id?: int|null, supplier_id?: int|null, default_cash_account_id?: int|null, amount: string, tax_amount?: string, frequency: string, interval?: int, next_due_at: string, ends_at?: string|null, notes?: string|null} $data */
        /** @var User $actor */
        [$business, $data, $actor] = $args;

        $businessId = (int) $business->getKey();

        self::assertTemplateData($business, $data);

        return DB::transaction(function () use ($business, $businessId, $data, $actor): RecurringExpense {
            $template = RecurringExpense::create([
                'business_id' => $businessId,
                'branch_id' => $data['branch_id'] ?? null,
                'gl_account_id' => (int) $data['gl_account_id'],
                'supplier_id' => $data['supplier_id'] ?? null,
                'default_cash_account_id' => $data['default_cash_account_id'] ?? null,
                'recurring_number' => app(DocumentNumberService::class)->next($businessId, null, 'recurring_expense', 'REXP-'),
                'amount' => (string) BigDecimal::of((string) $data['amount'])->toScale(4),
                'tax_amount' => (string) BigDecimal::of((string) ($data['tax_amount'] ?? '0.0000'))->toScale(4),
                'currency' => $business->base_currency,
                'frequency' => $data['frequency'],
                'interval' => (int) ($data['interval'] ?? 1),
                'next_due_at' => CarbonImmutable::parse((string) $data['next_due_at'])->toDateString(),
                'ends_at' => isset($data['ends_at']) ? CarbonImmutable::parse((string) $data['ends_at'])->toDateString() : null,
                'status' => RecurringExpense::STATUS_ACTIVE,
                'notes' => $data['notes'] ?? null,
                'created_by' => $actor->getKey(),
            ]);

            AuditLogger::record('recurring_expenses.created', $template, [
                'recurring_number' => $template->recurring_number,
                'amount' => (string) $template->amount,
                'frequency' => $template->frequency,
                'interval' => $template->interval,
                'next_due_at' => $template->next_due_at->toDateString(),
            ], $actor, $businessId);

            return $template;
        });
    }

    /**
     * The template validations, shared with the update action so
     * the two can never disagree about what a valid template is.
     *
     * @param  array{gl_account_id: int, branch_id?: int|null, supplier_id?: int|null, default_cash_account_id?: int|null, amount: string, tax_amount?: string, frequency: string, interval?: int, next_due_at: string, ends_at?: string|null, notes?: string|null}  $data
     */
    public static function assertTemplateData(Business $business, array $data): void
    {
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

        $defaultAccountId = $data['default_cash_account_id'] ?? null;

        if ($defaultAccountId !== null && ! CashAccount::query()->where('business_id', $businessId)->where('id', (int) $defaultAccountId)->exists()) {
            throw ValidationException::withMessages([
                'default_cash_account_id' => trans('expenses.pay_account_foreign'),
            ]);
        }

        $amount = BigDecimal::of((string) $data['amount']);
        $tax = BigDecimal::of((string) ($data['tax_amount'] ?? '0.0000'));

        if (! $amount->isPositive()) {
            throw ValidationException::withMessages([
                'amount' => trans('expenses.amount_positive'),
            ]);
        }

        if ($tax->isNegative() || $tax->isGreaterThanOrEqualTo($amount)) {
            throw ValidationException::withMessages([
                'tax_amount' => trans('expenses.tax_invalid'),
            ]);
        }

        if (! in_array($data['frequency'], RecurringExpense::FREQUENCIES, true)) {
            throw ValidationException::withMessages([
                'frequency' => trans('expenses.frequency_invalid'),
            ]);
        }

        if ((int) ($data['interval'] ?? 1) < 1) {
            throw ValidationException::withMessages([
                'interval' => trans('expenses.interval_invalid'),
            ]);
        }

        $nextDue = CarbonImmutable::parse((string) $data['next_due_at'])->startOfDay();

        if (isset($data['ends_at'])) {
            $ends = CarbonImmutable::parse((string) $data['ends_at'])->startOfDay();

            if ($ends->lessThan($nextDue)) {
                throw ValidationException::withMessages([
                    'ends_at' => trans('expenses.ends_before_start'),
                ]);
            }
        }
    }
}
