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
use App\Modules\Tax\Models\StampDutyRule;
use App\Modules\Tax\Services\StampDutyCalculator;
use App\Shared\Audit\AuditLogger;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Assesses the stamp duty on one document (F13.3): resolves
 * the active rule for the document type at the document's
 * date, computes the duty (a fixed amount per document or a
 * percentage of the document value, capped), creates the
 * assessment and posts its journal (Dr stamp duty expense /
 * Cr stamp duty payable). Returns null when no rule is in
 * force or the document total is below the rule's minimum —
 * the document posts normally with no assessment. The caller
 * runs inside its own transaction (the sales-invoice posting
 * hook); this action does not open another one.
 */
final class AssessStampDutyAction extends Action
{
    protected function handle(mixed ...$args): ?StampDutyAssessment
    {
        /** @var Business $business */
        /** @var string $documentType */
        /** @var int|null $documentId */
        /** @var BigDecimal $base */
        /** @var CarbonImmutable $date */
        /** @var User $actor */
        /** @var int|null $branchId */
        /** @var string|null $reference */
        [$business, $documentType, $documentId, $base, $date, $actor, $branchId, $reference] = $args;

        // A manual assessment names its rule; the automatic
        // hook (a sales invoice posting) resolves it.
        $givenRule = $args[8] ?? null;
        $calculator = app(StampDutyCalculator::class);
        $rule = $givenRule instanceof StampDutyRule ? $givenRule : $calculator->ruleFor($business, $documentType, $date);

        if ($rule === null) {
            return null;
        }

        $duty = $calculator->duty($base, $rule);

        if ($duty->isZero()) {
            return null;
        }

        $businessId = (int) $business->getKey();
        $dutyString = (string) $duty->toScale(4);
        $baseString = (string) $base->toScale(4);

        $expenseAccount = app(AccountMappingResolver::class)->accountFor($business, 'stamp_duty_expense');
        $payableAccount = app(AccountMappingResolver::class)->accountFor($business, 'stamp_duty_payable');

        if ($expenseAccount === null || $payableAccount === null) {
            throw ValidationException::withMessages([
                'stamp_duty' => trans('stamp_duty.account_missing'),
            ]);
        }

        $assessment = StampDutyAssessment::create([
            'business_id' => $businessId,
            'document_type' => $documentType,
            'document_id' => $documentId,
            'reference' => $reference,
            'rule_id' => $rule->getKey(),
            'base_amount' => $baseString,
            'duty_amount' => $dutyString,
            'status' => StampDutyAssessment::STATUS_PENDING,
            'period_start' => $calculator->monthStart($date)->format('Y-m-d'),
        ]);

        /** @var JournalEntry $journal */
        $journal = app(PostingService::class)->post(
            $business,
            'stamp_duty',
            (int) $assessment->getKey(),
            "SD-{$assessment->getKey()}",
            $business->base_currency,
            '1.00000000',
            CarbonImmutable::now(),
            [
                ['gl_account_id' => $expenseAccount->getKey(), 'debit' => $dutyString, 'credit' => '0.0000'],
                ['gl_account_id' => $payableAccount->getKey(), 'debit' => '0.0000', 'credit' => $dutyString],
            ],
            $branchId,
            $actor,
        );

        $assessment->update(['journal_entry_id' => $journal->getKey()]);

        AuditLogger::record('tax.stamp_duty_assessed', $assessment, [
            'document_type' => $documentType,
            'document_id' => $documentId,
            'base_amount' => $baseString,
            'duty_amount' => $dutyString,
            'journal_entry_id' => $journal->getKey(),
        ], $actor, $businessId);

        return $assessment;
    }
}
