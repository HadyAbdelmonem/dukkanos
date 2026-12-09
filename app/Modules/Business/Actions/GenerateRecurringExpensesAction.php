<?php

declare(strict_types=1);

namespace App\Modules\Business\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\Expense;
use App\Modules\Business\Models\RecurringExpense;
use App\Modules\Identity\Models\User;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Generates the due recurring expenses for one business (F9.3,
 * E9.6): every ACTIVE template whose `next_due_at` is on or
 * before $asOf (and inside its `ends_at`, when set) gets one
 * ACCRUED expense per due occurrence, each with its own
 * occurrence date. Generation never moves cash — the expenses
 * are unpaid until someone pays them explicitly.
 *
 * Idempotency has three layers, in order: the template row is
 * locked (`lockForUpdate`), so two workers serialise on the
 * same template; the occurrence is checked before insert; and
 * the UNIQUE index on the expense's (recurring_expense_id,
 * occurrence_date) is the backstop — a racing insert collides
 * on it and the loser advances past that occurrence instead of
 * failing the run. The command is safe to run twice: the second
 * run finds no due occurrence.
 */
final class GenerateRecurringExpensesAction extends Action
{
    protected function handle(mixed ...$args): int
    {
        /** @var Business $business */
        /** @var CarbonImmutable $asOf */
        [$business, $asOf] = $args;
        // Batch D: optional single-template scope for the
        // manual "generate now" on one template's page.
        $onlyTemplateId = isset($args[2]) ? (int) $args[2] : null;

        $generated = 0;

        $templates = RecurringExpense::query()
            ->where('business_id', $business->getKey())
            ->when($onlyTemplateId !== null, fn ($query) => $query->where('id', $onlyTemplateId))
            ->where('status', RecurringExpense::STATUS_ACTIVE)
            ->orderBy('id')
            ->get();

        foreach ($templates as $template) {
            $generated += $this->generateForTemplate($business, $template, $asOf);
        }

        return $generated;
    }

    private function generateForTemplate(Business $business, RecurringExpense $template, CarbonImmutable $asOf): int
    {
        return DB::transaction(function () use ($business, $template, $asOf): int {
            /** @var RecurringExpense $locked */
            $locked = RecurringExpense::query()->lockForUpdate()->findOrFail($template->getKey());

            $actor = $locked->creator;

            if (! $actor instanceof User) {
                Log::warning('recurring_expenses.skipped_no_creator', [
                    'business_id' => $business->getKey(),
                    'recurring_expense_id' => $locked->getKey(),
                ]);

                return 0;
            }

            $count = 0;

            while ($locked->isDueOn($asOf)) {
                $due = CarbonImmutable::parse($locked->next_due_at->toDateString());

                $exists = Expense::query()
                    ->where('recurring_expense_id', $locked->getKey())
                    ->whereDate('occurrence_date', $due->toDateString())
                    ->exists();

                if (! $exists) {
                    try {
                        app(CreateExpenseAction::class)(
                            $business,
                            [
                                'gl_account_id' => (int) $locked->gl_account_id,
                                'branch_id' => $locked->branch_id,
                                'supplier_id' => $locked->supplier_id,
                                'total_amount' => (string) BigDecimal::of((string) $locked->amount)->toScale(4),
                                'tax_amount' => (string) BigDecimal::of((string) $locked->tax_amount)->toScale(4),
                                'incurred_at' => $due->toDateString(),
                                'notes' => $locked->notes,
                                'recurring_expense_id' => (int) $locked->getKey(),
                                'occurrence_date' => $due->toDateString(),
                            ],
                            $actor,
                        );

                        $count++;
                    } catch (QueryException $e) {
                        // A racing worker inserted this occurrence
                        // between the check and the insert: the
                        // unique index let one win. Advance past
                        // it instead of failing the run.
                        if ((int) $e->getCode() !== 23000 && ! str_contains((string) $e->getMessage(), 'UNIQUE constraint failed')) {
                            throw $e;
                        }
                    }
                }

                $locked->update(['next_due_at' => $locked->nextDueAfter($due)->toDateString()]);
                $locked->refresh();
            }

            return $count;
        });
    }
}
