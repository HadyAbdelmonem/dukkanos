<?php

declare(strict_types=1);

namespace App\Modules\Installments\Services;

use App\Modules\Installments\Models\InstallmentPlan;
use App\Modules\Installments\Models\InstallmentRow;
use Carbon\CarbonImmutable;

/**
 * Refreshes the stored statuses (F15.1). The row status is a
 * CACHE of the computed status — payments allocate through
 * the generic payment flow, which knows nothing about
 * installments, so the plan page, the ageing report and the
 * tests refresh after a payment. Idempotent: a refresh with
 * no change writes nothing. A plan whose open rows are all
 * paid becomes `completed`.
 */
final class InstallmentPlanRefresher
{
    public function __construct(
        private readonly InstallmentStatusService $statuses,
    ) {}

    public function refresh(InstallmentPlan $plan, ?CarbonImmutable $today = null): InstallmentPlan
    {
        $today ??= CarbonImmutable::today();
        $graceDays = (int) $plan->late_fee_grace_days;

        foreach ($plan->rows()->get() as $row) {
            if (! in_array($row->status, [
                InstallmentRow::STATUS_PENDING,
                InstallmentRow::STATUS_DUE,
                InstallmentRow::STATUS_OVERDUE,
                InstallmentRow::STATUS_PARTIAL,
            ], true)) {
                continue;
            }

            $paid = $this->statuses->paidFor($row);
            $status = $this->statuses->statusFor($row, $paid, $today, $graceDays);

            if ($status === $row->status) {
                continue;
            }

            $updates = ['status' => $status];

            if ($status === InstallmentRow::STATUS_PAID) {
                $updates['paid_at'] = $today;
            }

            $row->update($updates);
        }

        if ($plan->isActive() && $this->statuses->planRemaining($plan)->isZero()) {
            $plan->update(['status' => InstallmentPlan::STATUS_COMPLETED]);
        }

        return $plan->fresh();
    }
}
