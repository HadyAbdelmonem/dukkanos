<?php

declare(strict_types=1);

namespace App\Modules\Installments\Services;

use App\Modules\Installments\Models\InstallmentPlan;
use App\Modules\Installments\Models\InstallmentRow;
use App\Modules\Payments\Models\PaymentAllocation;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/**
 * The installment ledger math (F15.1): the paid amount of a
 * row is the Σ active payment allocations on it (never stored
 * on the row, so the ledger can never drift from the payments),
 * and the status is computed from the date + the paid amount.
 */
final class InstallmentStatusService
{
    /** The Σ active allocations on a row (in the row's currency). */
    public function paidFor(InstallmentRow $row): BigDecimal
    {
        $paid = (string) PaymentAllocation::query()
            ->where('allocatable_type', 'installment')
            ->where('allocatable_id', (string) $row->getKey())
            ->where('status', PaymentAllocation::STATUS_ACTIVE)
            ->sum('allocated_amount');

        return BigDecimal::of($paid)->toScale(4, RoundingMode::HalfUp);
    }

    /** The row's outstanding: amount + assessed fee − waived fee − paid. */
    public function outstandingFor(InstallmentRow $row, ?BigDecimal $paid = null): BigDecimal
    {
        $paid ??= $this->paidFor($row);

        return BigDecimal::of((string) $row->amount)
            ->plus($row->feeOutstanding())
            ->minus($paid)
            ->toScale(4, RoundingMode::HalfUp);
    }

    /**
     * The row's status from the date + the paid amount (D3).
     * The grace days are the window before a late fee applies —
     * a row inside the grace is `due`, past it `overdue`.
     */
    public function statusFor(InstallmentRow $row, ?BigDecimal $paid, CarbonImmutable $today, int $graceDays): string
    {
        $paid ??= $this->paidFor($row);
        $outstanding = $this->outstandingFor($row, $paid);

        if ($outstanding->isLessThanOrEqualTo(BigDecimal::zero())) {
            return InstallmentRow::STATUS_PAID;
        }

        if ($paid->isGreaterThan(BigDecimal::zero())) {
            return InstallmentRow::STATUS_PARTIAL;
        }

        $today = $today->startOfDay();
        $dueDate = $row->due_date->startOfDay();

        if ($dueDate->isAfter($today)) {
            return InstallmentRow::STATUS_PENDING;
        }

        // Inside the grace window the row is due; past it, overdue.
        return $dueDate->addDays($graceDays)->isBefore($today)
            ? InstallmentRow::STATUS_OVERDUE
            : InstallmentRow::STATUS_DUE;
    }

    /** The plan's remaining balance: Σ outstanding of the open rows. */
    public function planRemaining(InstallmentPlan $plan): BigDecimal
    {
        $remaining = BigDecimal::zero();

        foreach ($plan->rows()->whereIn('status', [
            InstallmentRow::STATUS_PENDING,
            InstallmentRow::STATUS_DUE,
            InstallmentRow::STATUS_OVERDUE,
            InstallmentRow::STATUS_PARTIAL,
        ])->get() as $row) {
            $remaining = $remaining->plus($this->outstandingFor($row));
        }

        return $remaining->toScale(4, RoundingMode::HalfUp);
    }
}
