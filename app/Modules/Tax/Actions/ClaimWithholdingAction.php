<?php

declare(strict_types=1);

namespace App\Modules\Tax\Actions;

use App\Actions\Action;
use App\Modules\Accounting\Services\MatrixPostingService;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Tax\Models\WithholdingDeduction;
use App\Shared\Audit\AuditLogger;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Claims a receivable withholding deduction (F13.2): the
 * customer deducted the tax from a payment to the shop, and
 * the shop now uses the credit against its income tax due on
 * the return filed outside the system. The claim posts Dr
 * income tax expense / Cr withholding receivable, so the GL
 * credit balance falls by the claimed amount. Only a pending
 * receivable deduction can be claimed.
 */
final class ClaimWithholdingAction extends Action
{
    protected function handle(mixed ...$args): WithholdingDeduction
    {
        /** @var Business $business */
        /** @var WithholdingDeduction $deduction */
        /** @var User $actor */
        [$business, $deduction, $actor] = $args;

        if ((int) $deduction->business_id !== (int) $business->getKey()) {
            throw ValidationException::withMessages([
                'deduction' => trans('withholding.deduction_foreign'),
            ]);
        }

        if ($deduction->direction !== WithholdingDeduction::DIRECTION_RECEIVABLE) {
            throw ValidationException::withMessages([
                'deduction' => trans('withholding.claim_payable_refused'),
            ]);
        }

        if ($deduction->status !== WithholdingDeduction::STATUS_PENDING) {
            throw ValidationException::withMessages([
                'deduction' => trans('withholding.claim_not_pending'),
            ]);
        }

        $now = CarbonImmutable::now();
        $amount = (string) BigDecimal::of($deduction->withheld_amount)->toScale(4);

        return DB::transaction(function () use ($business, $deduction, $actor, $now, $amount): WithholdingDeduction {
            app(MatrixPostingService::class)->postMultiLine(
                $business,
                [
                    ['role' => 'income_tax_expense', 'side' => 'debit', 'amount' => $amount],
                    ['role' => 'withholding_tax_receivable', 'side' => 'credit', 'amount' => $amount],
                ],
                $business->base_currency,
                '1.00000000',
                $now,
                'withholding_claim',
                (int) $deduction->getKey(),
                "WHT-CLM-{$deduction->getKey()}",
                $actor,
                null,
            );

            $deduction->update([
                'status' => WithholdingDeduction::STATUS_CLAIMED,
                'claimed_at' => $now->toDateTimeString(),
            ]);

            AuditLogger::record('tax.withholding_claimed', $deduction, [
                'withheld_amount' => $amount,
            ], $actor, (int) $business->getKey());

            return $deduction;
        });
    }
}
