<?php

declare(strict_types=1);

namespace App\Modules\Business\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\RecurringExpense;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Pauses or resumes a recurring expense template (F9.3, E9.6).
 * Pausing stops generation: a paused template owes nothing.
 * Resuming does NOT backfill the occurrences missed while
 * paused — `next_due_at` advances past today first, so the
 * template continues from its next real due date and the
 * skipped interval is recorded in the audit, not silently
 * generated as a burst of catch-up expenses.
 */
final class SetRecurringExpenseStatusAction extends Action
{
    protected function handle(mixed ...$args): RecurringExpense
    {
        /** @var Business $business */
        /** @var RecurringExpense $template */
        /** @var string $status */
        /** @var User $actor */
        [$business, $template, $status, $actor] = $args;

        if ((int) $template->business_id !== (int) $business->getKey()) {
            throw ValidationException::withMessages([
                'recurring_expense' => trans('expenses.recurring_foreign'),
            ]);
        }

        if (! in_array($status, RecurringExpense::STATUSES, true)) {
            throw ValidationException::withMessages([
                'status' => trans('expenses.status_invalid'),
            ]);
        }

        if ($template->status === $status) {
            throw ValidationException::withMessages([
                'status' => trans('expenses.status_unchanged'),
            ]);
        }

        return DB::transaction(function () use ($business, $template, $status, $actor): RecurringExpense {
            $changes = [
                'recurring_number' => $template->recurring_number,
                'from' => $template->status,
                'to' => $status,
            ];

            if ($status === RecurringExpense::STATUS_ACTIVE) {
                // Resume: skip the occurrences missed while paused.
                // The comparison is on DATE strings: $today is the
                // business-local day and the due date is a calendar
                // date, so a timezone offset must never make a
                // due-today occurrence look missed (or vice versa).
                $today = CarbonImmutable::now($business->timezone)->toDateString();
                $skipped = [];
                $dueDate = $template->next_due_at->toDateString();

                while ($dueDate <= $today) {
                    $skipped[] = $dueDate;
                    $dueDate = $template->nextDueAfter(CarbonImmutable::parse($dueDate))->toDateString();
                }

                $template->update([
                    'status' => $status,
                    'next_due_at' => $dueDate,
                ]);

                $changes['skipped_occurrences'] = $skipped;
                $changes['next_due_at'] = $dueDate;
            } else {
                $template->update(['status' => $status]);
            }

            AuditLogger::record('recurring_expenses.status_changed', $template->fresh(), $changes, $actor, (int) $business->getKey());

            return $template->fresh();
        });
    }
}
