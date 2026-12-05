<?php

declare(strict_types=1);

namespace App\Modules\Installments\Actions;

use App\Actions\Action;
use App\Modules\Accounting\Services\MatrixPostingService;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Installments\Models\InstallmentRow;
use App\Shared\Audit\AuditLogger;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Waives the late fee on one installment row (F15.1, D5):
 * the unwaived part is reversed (Dr other_income / Cr
 * receivables, in the invoice currency at the stored rate)
 * and the row's waived_fee_amount grows by it, so the row's
 * outstanding falls back. The original fee journal is kept;
 * the waiver journal is found by its source
 * (installment_late_fee_waiver + the row id).
 */
final class WaiveLateFeeAction extends Action
{
    protected function handle(mixed ...$args): InstallmentRow
    {
        /** @var Business $business */
        /** @var InstallmentRow $row */
        /** @var User $actor */
        [$business, $row, $actor] = $args;

        $businessId = (int) $business->getKey();
        $plan = $row->plan;

        if ((int) $plan->business_id !== $businessId || ! $plan->isActive()) {
            throw ValidationException::withMessages([
                'installment_row' => trans('installments.plan_not_active'),
            ]);
        }

        $unwaived = $row->feeOutstanding();

        if ($unwaived->isLessThanOrEqualTo(BigDecimal::zero())) {
            throw ValidationException::withMessages([
                'installment_row' => trans('installments.late_fee_nothing_to_waive'),
            ]);
        }

        $invoice = $plan->salesInvoice;

        return DB::transaction(function () use ($business, $businessId, $row, $plan, $actor, $unwaived, $invoice): InstallmentRow {
            $journal = app(MatrixPostingService::class)->postMultiLine(
                $business,
                [
                    ['role' => 'other_income', 'side' => 'debit', 'amount' => (string) $unwaived->toScale(4, RoundingMode::HalfUp)],
                    ['role' => 'receivables', 'side' => 'credit', 'amount' => (string) $unwaived->toScale(4, RoundingMode::HalfUp)],
                ],
                (string) $invoice->currency,
                (string) $invoice->exchange_rate,
                CarbonImmutable::today(),
                'installment_late_fee_waiver',
                (int) $row->getKey(),
                $invoice->document_number.'-'.$row->number,
                $actor,
                $invoice->branch_id,
            );

            $row->update([
                'waived_fee_amount' => (string) BigDecimal::of((string) $row->waived_fee_amount)
                    ->plus($unwaived)
                    ->toScale(4, RoundingMode::HalfUp),
            ]);

            AuditLogger::record('installments.late_fee_waived', $row, [
                'installment_plan_id' => $plan->getKey(),
                'number' => $row->number,
                'waived_amount' => (string) $unwaived->toScale(4, RoundingMode::HalfUp),
                'journal_entry_id' => $journal->getKey(),
            ], $actor, $businessId);

            return $row->fresh();
        });
    }
}
