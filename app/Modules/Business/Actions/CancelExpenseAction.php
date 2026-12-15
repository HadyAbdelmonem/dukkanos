<?php

declare(strict_types=1);

namespace App\Modules\Business\Actions;

use App\Actions\Action;
use App\Modules\Accounting\Services\PostingService;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\Expense;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cancels an expense (F9.3). Allowed ONLY while unpaid: once
 * money has moved, the expense cannot be cancelled — its
 * correction path is a stated residual, not a silent edit.
 * Cancel posts the accrual's exact reversal (every leg flipped,
 * same accounts, same amounts) at now() in the current open
 * period, and the expense is never deleted — the cancelled row
 * and both journals stay on the record.
 */
final class CancelExpenseAction extends Action
{
    protected function handle(mixed ...$args): Expense
    {
        /** @var Business $business */
        /** @var Expense $expense */
        /** @var string|null $reason */
        /** @var User $actor */
        [$business, $expense, $reason, $actor] = $args;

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

        if (! BigDecimal::of($expense->paidAmount())->isZero()) {
            throw ValidationException::withMessages([
                'status' => trans('expenses.cancel_paid_refused'),
            ]);
        }

        if ($reason === null || trim($reason) === '') {
            throw ValidationException::withMessages([
                'reason' => trans('expenses.cancel_reason_required'),
            ]);
        }

        $accrual = $expense->accrualJournal;

        if ($accrual === null) {
            throw ValidationException::withMessages([
                'status' => trans('expenses.accrual_missing'),
            ]);
        }

        return DB::transaction(function () use ($business, $expense, $reason, $actor, $accrual): Expense {
            $now = CarbonImmutable::now();

            $accrual->loadMissing('lines');

            $flipped = $accrual->lines->map(fn ($line) => [
                'gl_account_id' => (int) $line->gl_account_id,
                'debit' => (string) $line->credit,
                'credit' => (string) $line->debit,
            ])->all();

            $journal = app(PostingService::class)->post(
                $business,
                'expense_cancel',
                (int) $expense->getKey(),
                $expense->expense_number,
                $expense->currency,
                '1',
                $now,
                $flipped,
                $expense->branch_id,
                $actor,
            );

            $expense->update([
                'status' => Expense::STATUS_CANCELLED,
                'cancelled_by' => $actor->getKey(),
                'cancelled_at' => $now,
                'cancel_reason' => $reason,
                'cancel_journal_entry_id' => $journal->getKey(),
            ]);

            AuditLogger::record('expenses.cancelled', $expense->fresh(), [
                'expense_number' => $expense->expense_number,
                'reason' => $reason,
            ], $actor, (int) $business->getKey());

            return $expense->fresh();
        });
    }
}
