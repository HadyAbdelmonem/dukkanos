<?php

declare(strict_types=1);

namespace App\Modules\Installments\Actions;

use App\Actions\Action;
use App\Modules\Accounting\Services\MatrixPostingService;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Installments\Models\InstallmentRow;
use App\Modules\Installments\Services\InstallmentStatusService;
use App\Shared\Audit\AuditLogger;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Assesses the late fee on one installment row (F15.1, D5):
 * when the row is overdue past the grace days and the plan's
 * policy percent is > 0, the fee is the row's outstanding ×
 * the percent, posted Dr receivables / Cr other_income in the
 * invoice currency at the stored rate, and added to the row's
 * fee_amount (so the row's outstanding grows). One assessment
 * per row — a second assessment is refused (idempotent).
 *
 * @param  array{today?: string|null}  $data
 */
final class AssessLateFeeAction extends Action
{
    protected function handle(mixed ...$args): InstallmentRow
    {
        /** @var Business $business */
        /** @var InstallmentRow $row */
        /** @var array{today?: string|null} $data */
        /** @var User $actor */
        [$business, $row, $data, $actor] = $args;

        $businessId = (int) $business->getKey();
        $plan = $row->plan;

        if ((int) $plan->business_id !== $businessId || ! $plan->isActive()) {
            throw ValidationException::withMessages([
                'installment_row' => trans('installments.plan_not_active'),
            ]);
        }

        if (! $row->isOpen()) {
            throw ValidationException::withMessages([
                'installment_row' => trans('installments.row_not_open'),
            ]);
        }

        $percent = BigDecimal::of((string) $plan->late_fee_percent);

        if ($percent->isLessThanOrEqualTo(BigDecimal::zero())) {
            throw ValidationException::withMessages([
                'installment_row' => trans('installments.late_fee_disabled'),
            ]);
        }

        if (BigDecimal::of((string) $row->fee_amount)->isPositive()) {
            throw ValidationException::withMessages([
                'installment_row' => trans('installments.late_fee_assessed'),
            ]);
        }

        $today = isset($data['today'])
            ? CarbonImmutable::parse((string) $data['today'])
            : CarbonImmutable::today();

        $graceEnd = $row->due_date->startOfDay()->addDays((int) $plan->late_fee_grace_days);

        if (! $graceEnd->isBefore($today->startOfDay())) {
            throw ValidationException::withMessages([
                'installment_row' => trans('installments.late_fee_not_due'),
            ]);
        }

        $statuses = app(InstallmentStatusService::class);
        $outstanding = $statuses->outstandingFor($row);

        if ($outstanding->isLessThanOrEqualTo(BigDecimal::zero())) {
            throw ValidationException::withMessages([
                'installment_row' => trans('installments.row_not_open'),
            ]);
        }

        $fee = $outstanding
            ->multipliedBy($percent)
            ->dividedBy('100', 4, RoundingMode::HalfUp)
            ->toScale(4, RoundingMode::HalfUp);

        if ($fee->isLessThanOrEqualTo(BigDecimal::zero())) {
            throw ValidationException::withMessages([
                'installment_row' => trans('installments.late_fee_zero'),
            ]);
        }

        $invoice = $plan->salesInvoice;

        return DB::transaction(function () use ($business, $businessId, $row, $plan, $actor, $fee, $invoice, $today): InstallmentRow {
            $journal = app(MatrixPostingService::class)->postMultiLine(
                $business,
                [
                    ['role' => 'receivables', 'side' => 'debit', 'amount' => (string) $fee],
                    ['role' => 'other_income', 'side' => 'credit', 'amount' => (string) $fee],
                ],
                (string) $invoice->currency,
                (string) $invoice->exchange_rate,
                $today,
                'installment_late_fee',
                (int) $row->getKey(),
                $invoice->document_number.'-'.$row->number,
                $actor,
                $invoice->branch_id,
            );

            $row->update([
                'fee_amount' => (string) $fee,
                'fee_journal_entry_id' => $journal->getKey(),
            ]);

            AuditLogger::record('installments.late_fee_assessed', $row, [
                'installment_plan_id' => $plan->getKey(),
                'number' => $row->number,
                'fee_amount' => (string) $fee,
                'journal_entry_id' => $journal->getKey(),
            ], $actor, $businessId);

            return $row->fresh();
        });
    }
}
