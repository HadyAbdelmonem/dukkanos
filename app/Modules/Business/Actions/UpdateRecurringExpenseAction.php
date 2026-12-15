<?php

declare(strict_types=1);

namespace App\Modules\Business\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\RecurringExpense;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Edits a recurring expense template (F9.3, E9.6). The edit
 * applies to FUTURE occurrences only — already generated
 * expenses are untouched, and the change is audited with the
 * before/after values so the history shows exactly what
 * changed and when. Currency never changes: the template was
 * created in the business base currency.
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
final class UpdateRecurringExpenseAction extends Action
{
    protected function handle(mixed ...$args): RecurringExpense
    {
        /** @var Business $business */
        /** @var RecurringExpense $template */
        /** @var array{gl_account_id: int, branch_id?: int|null, supplier_id?: int|null, default_cash_account_id?: int|null, amount: string, tax_amount?: string, frequency: string, interval?: int, next_due_at: string, ends_at?: string|null, notes?: string|null} $data */
        /** @var User $actor */
        [$business, $template, $data, $actor] = $args;

        if ((int) $template->business_id !== (int) $business->getKey()) {
            throw ValidationException::withMessages([
                'recurring_expense' => trans('expenses.recurring_foreign'),
            ]);
        }

        CreateRecurringExpenseAction::assertTemplateData($business, $data);

        $before = $template->only(['gl_account_id', 'branch_id', 'supplier_id', 'default_cash_account_id', 'amount', 'tax_amount', 'frequency', 'interval', 'next_due_at', 'ends_at', 'notes']);

        return DB::transaction(function () use ($business, $template, $data, $actor, $before): RecurringExpense {
            $template->update([
                'branch_id' => $data['branch_id'] ?? null,
                'gl_account_id' => (int) $data['gl_account_id'],
                'supplier_id' => $data['supplier_id'] ?? null,
                'default_cash_account_id' => $data['default_cash_account_id'] ?? null,
                'amount' => (string) BigDecimal::of((string) $data['amount'])->toScale(4),
                'tax_amount' => (string) BigDecimal::of((string) ($data['tax_amount'] ?? '0.0000'))->toScale(4),
                'frequency' => $data['frequency'],
                'interval' => (int) ($data['interval'] ?? 1),
                'next_due_at' => CarbonImmutable::parse((string) $data['next_due_at'])->toDateString(),
                'ends_at' => isset($data['ends_at']) ? CarbonImmutable::parse((string) $data['ends_at'])->toDateString() : null,
                'notes' => $data['notes'] ?? null,
            ]);

            AuditLogger::record('recurring_expenses.updated', $template->fresh(), [
                'recurring_number' => $template->recurring_number,
                'before' => $before,
                'after' => $template->fresh()->only(['gl_account_id', 'branch_id', 'supplier_id', 'default_cash_account_id', 'amount', 'tax_amount', 'frequency', 'interval', 'next_due_at', 'ends_at', 'notes']),
            ], $actor, (int) $business->getKey());

            return $template->fresh();
        });
    }
}
