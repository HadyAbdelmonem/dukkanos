<?php

declare(strict_types=1);

namespace App\Modules\Tax\Actions;

use App\Actions\Action;
use App\Modules\Accounting\Services\MatrixPostingService;
use App\Modules\Accounting\Support\PostingMatrix;
use App\Modules\Business\Actions\RecordCashMovementAction;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\CashAccountMovement;
use App\Modules\Identity\Models\User;
use App\Modules\Payments\Services\PaymentPostingService;
use App\Modules\Tax\Models\StampDutyAssessment;
use App\Modules\Tax\Models\StampDutyRemittance;
use App\Modules\Tax\Services\StampDutyService;
use App\Shared\Audit\AuditLogger;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Remits the stamp duty to the ETA for one month (F13.3):
 * all pending assessments of the month are paid from one
 * cash account in one journal (Dr stamp duty payable / Cr
 * cash) and marked remitted. A month with no pending
 * assessments is refused (nothing to remit).
 */
final class RemitStampDutyAction extends Action
{
    protected function handle(mixed ...$args): StampDutyRemittance
    {
        /** @var Business $business */
        /** @var CarbonImmutable $periodStart */
        /** @var CashAccount $cashAccount */
        /** @var User $actor */
        [$business, $periodStart, $cashAccount, $actor] = $args;

        $businessId = (int) $business->getKey();

        if ((int) $cashAccount->business_id !== $businessId) {
            throw ValidationException::withMessages([
                'cash_account_id' => trans('stamp_duty.cash_account_foreign'),
            ]);
        }

        if ($cashAccount->currency !== $business->base_currency) {
            throw ValidationException::withMessages([
                'cash_account_id' => trans('stamp_duty.cash_account_currency'),
            ]);
        }

        $assessments = app(StampDutyService::class)->pendingForMonth($business, $periodStart);

        if ($assessments === []) {
            throw ValidationException::withMessages([
                'period_start' => trans('stamp_duty.nothing_to_remit'),
            ]);
        }

        $total = BigDecimal::zero();

        foreach ($assessments as $assessment) {
            $total = $total->plus(BigDecimal::of($assessment->duty_amount));
        }

        $totalString = (string) $total->toScale(4);
        $now = CarbonImmutable::now();

        return DB::transaction(function () use ($business, $businessId, $periodStart, $cashAccount, $actor, $assessments, $totalString, $now): StampDutyRemittance {
            $remittance = StampDutyRemittance::create([
                'business_id' => $businessId,
                'cash_account_id' => $cashAccount->getKey(),
                'period_start' => $periodStart->format('Y-m-d'),
                'total_amount' => $totalString,
                'remitted_by' => $actor->getKey(),
                'remitted_at' => $now->toDateTimeString(),
            ]);

            // The cash leg uses the same matrix row as a supplier
            // payment's cash leg (the account type decides the role).
            $methodKey = PaymentPostingService::methodKeyFor($cashAccount);
            $row = PostingMatrix::row('supplier_payment', $methodKey);

            if ($row === null) {
                throw ValidationException::withMessages([
                    'cash_account_id' => trans('stamp_duty.cash_account_unsupported'),
                ]);
            }

            $journal = app(MatrixPostingService::class)->postMultiLine(
                $business,
                [
                    ['role' => 'stamp_duty_payable', 'side' => 'debit', 'amount' => $totalString],
                    ['role' => (string) $row['credit'], 'side' => 'credit', 'amount' => $totalString],
                ],
                $business->base_currency,
                '1.00000000',
                $now,
                'stamp_duty_remittance',
                (int) $remittance->getKey(),
                "SD-REM-{$remittance->getKey()}",
                $actor,
                $cashAccount->branch_id,
            );

            $remittance->update(['journal_entry_id' => $journal->getKey()]);

            app(RecordCashMovementAction::class)(
                $business,
                $cashAccount,
                CashAccountMovement::DIRECTION_OUT,
                $totalString,
                $business->base_currency,
                'stamp_duty_remittance',
                'stamp_duty_remittance',
                (int) $remittance->getKey(),
                "SD-REM-{$remittance->getKey()}",
                ['period_start' => $periodStart->format('Y-m-d')],
                $actor,
            );

            foreach ($assessments as $assessment) {
                $assessment->update([
                    'status' => StampDutyAssessment::STATUS_REMITTED,
                    'remitted_at' => $now->toDateTimeString(),
                ]);
            }

            AuditLogger::record('tax.stamp_duty_remitted', $remittance, [
                'period_start' => $periodStart->format('Y-m-d'),
                'total_amount' => $totalString,
                'assessments' => count($assessments),
            ], $actor, $businessId);

            return $remittance;
        });
    }
}
