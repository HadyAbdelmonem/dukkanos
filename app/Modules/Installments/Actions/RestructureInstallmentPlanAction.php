<?php

declare(strict_types=1);

namespace App\Modules\Installments\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Installments\Models\InstallmentPlan;
use App\Modules\Installments\Models\InstallmentRow;
use App\Modules\Installments\Services\InstallmentPlanRefresher;
use App\Modules\Installments\Services\InstallmentScheduleService;
use App\Modules\Installments\Services\InstallmentStatusService;
use App\Shared\Audit\AuditLogger;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Restructure (F15.1, D7): regenerate the schedule from the
 * remaining balance with a new count/interval/start date.
 * The old unpaid rows are marked `restructured` and KEPT for
 * history (never deleted); the new rows continue the numbering.
 * No journal — rescheduling only. Needs `installments.manage`
 * (the policy) + an audit record.
 *
 * @param  array{installment_count: int, interval?: string|null, start_date?: string|null, notes?: string|null}  $data
 */
final class RestructureInstallmentPlanAction extends Action
{
    protected function handle(mixed ...$args): InstallmentPlan
    {
        /** @var Business $business */
        /** @var InstallmentPlan $plan */
        /** @var array{installment_count: int, interval?: string|null, start_date?: string|null, notes?: string|null} $data */
        /** @var User $actor */
        [$business, $plan, $data, $actor] = $args;

        $businessId = (int) $business->getKey();

        if (! $plan->isActive()) {
            throw ValidationException::withMessages([
                'installment_plan' => trans('installments.plan_not_active'),
            ]);
        }

        // Row statuses are a cache of the computed status
        // (F15.1, D3): a payment made through the generic
        // payment flow does not update them, so refresh first
        // or a fully-paid row would be restructured as open.
        $plan = app(InstallmentPlanRefresher::class)->refresh($plan);

        $remaining = app(InstallmentStatusService::class)->planRemaining($plan);

        if ($remaining->isLessThanOrEqualTo(BigDecimal::zero())) {
            throw ValidationException::withMessages([
                'installment_plan' => trans('installments.plan_no_balance'),
            ]);
        }

        $count = (int) $data['installment_count'];
        $interval = ($data['interval'] ?? $plan->interval) !== '' ? (string) ($data['interval'] ?? $plan->interval) : $plan->interval;

        if (! in_array($interval, InstallmentPlan::INTERVALS, true)) {
            throw ValidationException::withMessages([
                'interval' => trans('installments.interval_invalid'),
            ]);
        }

        $startDate = isset($data['start_date']) && $data['start_date'] !== ''
            ? CarbonImmutable::parse((string) $data['start_date'])
            : CarbonImmutable::today();

        return DB::transaction(function () use ($businessId, $plan, $data, $actor, $remaining, $count, $interval, $startDate): InstallmentPlan {
            $openRows = $plan->rows()->whereIn('status', [
                InstallmentRow::STATUS_PENDING,
                InstallmentRow::STATUS_DUE,
                InstallmentRow::STATUS_OVERDUE,
                InstallmentRow::STATUS_PARTIAL,
            ])->get();

            foreach ($openRows as $row) {
                $row->update(['status' => InstallmentRow::STATUS_RESTRUCTURED]);
            }

            $lastNumber = (int) ($plan->rows()->max('number') ?? 0);
            $schedule = app(InstallmentScheduleService::class)->generate($remaining, $count, $interval, $startDate);

            foreach ($schedule as $index => $row) {
                $plan->rows()->create([
                    'number' => $lastNumber + $index + 1,
                    'due_date' => $row['due_date'],
                    'amount' => $row['amount'],
                    'fee_amount' => '0.0000',
                    'waived_fee_amount' => '0.0000',
                    'status' => 'pending',
                ]);
            }

            $plan->update([
                'installment_count' => $count,
                'interval' => $interval,
                'start_date' => $startDate,
                'restructure_count' => $plan->restructure_count + 1,
                'notes' => $data['notes'] ?? $plan->notes,
            ]);

            AuditLogger::record('installments.plan_restructured', $plan, [
                'sales_invoice_id' => $plan->sales_invoice_id,
                'remaining_amount' => (string) $remaining->toScale(4, RoundingMode::HalfUp),
                'installment_count' => $count,
                'interval' => $interval,
                'restructure_count' => $plan->restructure_count,
            ], $actor, $businessId);

            return $plan->fresh();
        });
    }
}
