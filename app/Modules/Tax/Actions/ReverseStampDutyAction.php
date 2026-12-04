<?php

declare(strict_types=1);

namespace App\Modules\Tax\Actions;

use App\Actions\Action;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Services\PostingService;
use App\Modules\Accounting\Support\AccountMappingResolver;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Tax\Models\StampDutyAssessment;
use App\Shared\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Reverses one stamp duty assessment (F13.3): the assessment
 * is marked reversed and a reversal journal flips its lines
 * (Dr stamp duty payable / Cr stamp duty expense). A pending
 * assessment only — a remitted assessment cannot be reversed
 * (its money already left the cash account); a reversed one
 * cannot be reversed twice.
 */
final class ReverseStampDutyAction extends Action
{
    protected function handle(mixed ...$args): StampDutyAssessment
    {
        /** @var Business $business */
        /** @var StampDutyAssessment $assessment */
        /** @var User $actor */
        /** @var int|null $branchId */
        [$business, $assessment, $actor, $branchId] = $args;

        if ($assessment->status !== StampDutyAssessment::STATUS_PENDING) {
            throw ValidationException::withMessages([
                'stamp_duty' => trans('stamp_duty.assessment_not_reversible'),
            ]);
        }

        $expenseAccount = app(AccountMappingResolver::class)->accountFor($business, 'stamp_duty_expense');
        $payableAccount = app(AccountMappingResolver::class)->accountFor($business, 'stamp_duty_payable');

        if ($expenseAccount === null || $payableAccount === null) {
            throw ValidationException::withMessages([
                'stamp_duty' => trans('stamp_duty.account_missing'),
            ]);
        }

        $dutyString = (string) $assessment->duty_amount;

        /** @var JournalEntry $journal */
        $journal = app(PostingService::class)->post(
            $business,
            'stamp_duty_reversal',
            (int) $assessment->getKey(),
            "SD-REV-{$assessment->getKey()}",
            $business->base_currency,
            '1.00000000',
            CarbonImmutable::now(),
            [
                ['gl_account_id' => $payableAccount->getKey(), 'debit' => $dutyString, 'credit' => '0.0000'],
                ['gl_account_id' => $expenseAccount->getKey(), 'debit' => '0.0000', 'credit' => $dutyString],
            ],
            $branchId,
            $actor,
        );

        $assessment->update(['status' => StampDutyAssessment::STATUS_REVERSED]);

        AuditLogger::record('tax.stamp_duty_reversed', $assessment, [
            'duty_amount' => $dutyString,
            'journal_entry_id' => $journal->getKey(),
        ], $actor, (int) $business->getKey());

        return $assessment;
    }
}
