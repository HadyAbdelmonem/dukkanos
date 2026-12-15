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
use App\Modules\Tax\Models\WithholdingDeduction;
use App\Modules\Tax\Models\WithholdingRemittance;
use App\Modules\Tax\Services\WithholdingService;
use App\Shared\Audit\AuditLogger;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Remits the withheld tax to the ETA for one Form 41 quarter
 * (F13.2): all pending payable deductions of the quarter are
 * paid from one cash account in one journal (Dr withholding
 * payable / Cr cash) and marked remitted. A quarter with no
 * pending deductions is refused (nothing to remit).
 */
final class RemitWithholdingAction extends Action
{
    protected function handle(mixed ...$args): WithholdingRemittance
    {
        /** @var Business $business */
        /** @var CarbonImmutable $periodStart */
        /** @var CashAccount $cashAccount */
        /** @var User $actor */
        [$business, $periodStart, $cashAccount, $actor] = $args;

        $businessId = (int) $business->getKey();

        if ((int) $cashAccount->business_id !== $businessId) {
            throw ValidationException::withMessages([
                'cash_account_id' => trans('withholding.cash_account_foreign'),
            ]);
        }

        if ($cashAccount->currency !== $business->base_currency) {
            throw ValidationException::withMessages([
                'cash_account_id' => trans('withholding.cash_account_currency'),
            ]);
        }

        $deductions = app(WithholdingService::class)
            ->pendingForQuarter($business, $periodStart, WithholdingDeduction::DIRECTION_PAYABLE);

        if ($deductions === []) {
            throw ValidationException::withMessages([
                'period_start' => trans('withholding.nothing_to_remit'),
            ]);
        }

        $total = BigDecimal::zero();

        foreach ($deductions as $deduction) {
            $total = $total->plus(BigDecimal::of($deduction->withheld_amount));
        }

        $totalString = (string) $total->toScale(4);
        $now = CarbonImmutable::now();

        return DB::transaction(function () use ($business, $businessId, $periodStart, $cashAccount, $actor, $deductions, $totalString, $now): WithholdingRemittance {
            $remittance = WithholdingRemittance::create([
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
                    'cash_account_id' => trans('withholding.cash_account_unsupported'),
                ]);
            }

            $journal = app(MatrixPostingService::class)->postMultiLine(
                $business,
                [
                    ['role' => 'withholding_tax_payable', 'side' => 'debit', 'amount' => $totalString],
                    ['role' => (string) $row['credit'], 'side' => 'credit', 'amount' => $totalString],
                ],
                $business->base_currency,
                '1.00000000',
                $now,
                'withholding_remittance',
                (int) $remittance->getKey(),
                "WHT-REM-{$remittance->getKey()}",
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
                'withholding_remittance',
                'withholding_remittance',
                (int) $remittance->getKey(),
                "WHT-REM-{$remittance->getKey()}",
                ['period_start' => $periodStart->format('Y-m-d')],
                $actor,
            );

            foreach ($deductions as $deduction) {
                $deduction->update([
                    'status' => WithholdingDeduction::STATUS_REMITTED,
                    'remitted_at' => $now->toDateTimeString(),
                ]);
            }

            AuditLogger::record('tax.withholding_remitted', $remittance, [
                'period_start' => $periodStart->format('Y-m-d'),
                'total_amount' => $totalString,
                'deductions' => count($deductions),
            ], $actor, $businessId);

            return $remittance;
        });
    }
}
