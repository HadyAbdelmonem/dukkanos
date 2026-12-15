<?php

declare(strict_types=1);

namespace App\Modules\Installments\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Installments\Models\InstallmentPlan;
use App\Modules\Installments\Models\InstallmentRow;
use App\Modules\Installments\Services\InstallmentStatusService;
use App\Shared\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cancels a plan (F15.1, D12): allowed only while NO row has
 * been paid — otherwise the plan must be settled or
 * restructured. The plan + its open rows are marked cancelled;
 * the invoice itself is untouched (its outstanding returns to
 * the normal credit flow). The down payment stays — it is a
 * receipt on the invoice, not part of the plan.
 */
final class CancelInstallmentPlanAction extends Action
{
    protected function handle(mixed ...$args): InstallmentPlan
    {
        /** @var Business $business */
        /** @var InstallmentPlan $plan */
        /** @var User $actor */
        [$business, $plan, $actor] = $args;

        $businessId = (int) $business->getKey();

        if (! $plan->isActive()) {
            throw ValidationException::withMessages([
                'installment_plan' => trans('installments.plan_not_active'),
            ]);
        }

        $statuses = app(InstallmentStatusService::class);

        foreach ($plan->rows()->get() as $row) {
            if ($statuses->paidFor($row)->isPositive()) {
                throw ValidationException::withMessages([
                    'installment_plan' => trans('installments.plan_has_payments'),
                ]);
            }
        }

        return DB::transaction(function () use ($businessId, $plan, $actor): InstallmentPlan {
            $plan->rows()->whereIn('status', [
                InstallmentRow::STATUS_PENDING,
                InstallmentRow::STATUS_DUE,
                InstallmentRow::STATUS_OVERDUE,
                InstallmentRow::STATUS_PARTIAL,
            ])->update(['status' => InstallmentRow::STATUS_CANCELLED]);

            $plan->update(['status' => InstallmentPlan::STATUS_CANCELLED]);

            AuditLogger::record('installments.plan_cancelled', $plan, [
                'sales_invoice_id' => $plan->sales_invoice_id,
            ], $actor, $businessId);

            return $plan->fresh();
        });
    }
}
