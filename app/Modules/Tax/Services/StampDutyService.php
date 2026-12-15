<?php

declare(strict_types=1);

namespace App\Modules\Tax\Services;

use App\Modules\Accounting\Models\JournalEntryLine;
use App\Modules\Accounting\Support\AccountMappingResolver;
use App\Modules\Business\Models\Business;
use App\Modules\Tax\Models\StampDutyAssessment;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/**
 * The stamp duty balances and the monthly summary (F13.3).
 * The GL is the source of truth: the payable balance is the
 * Cr − Dr balance of `stamp_duty_payable` (the F11
 * trial-balance pattern — posted entries only, all time).
 * The assessment rows carry the lifecycle (pending /
 * remitted / reversed).
 */
final class StampDutyService
{
    public function payableBalance(Business $business): BigDecimal
    {
        $account = app(AccountMappingResolver::class)->accountFor($business, 'stamp_duty_payable');

        if ($account === null) {
            return BigDecimal::zero();
        }

        $totals = JournalEntryLine::query()
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_entry_lines.journal_entry_id')
            ->where('journal_entries.business_id', $business->getKey())
            ->whereIn('journal_entries.status', ['posted', 'reversed'])
            ->where('journal_entry_lines.gl_account_id', $account->getKey())
            ->selectRaw('COALESCE(SUM(base_debit), 0) as debit, COALESCE(SUM(base_credit), 0) as credit')
            ->first();

        if ($totals === null) {
            return BigDecimal::zero();
        }

        return BigDecimal::of((string) $totals->credit)->minus(BigDecimal::of((string) $totals->debit));
    }

    /**
     * @return list<StampDutyAssessment>
     */
    public function pendingForMonth(Business $business, CarbonImmutable $periodStart): array
    {
        return StampDutyAssessment::query()
            ->where('business_id', $business->getKey())
            ->where('status', StampDutyAssessment::STATUS_PENDING)
            ->whereDate('period_start', $periodStart->format('Y-m-d'))
            ->orderBy('id')
            ->get()
            ->all();
    }

    /**
     * @return array{payable: string, pending: string}
     */
    public function summary(Business $business): array
    {
        $pending = StampDutyAssessment::query()
            ->where('business_id', $business->getKey())
            ->where('status', StampDutyAssessment::STATUS_PENDING)
            ->sum('duty_amount');

        return [
            'payable' => (string) $this->payableBalance($business)->toScale(4),
            'pending' => (string) BigDecimal::of($pending)->toScale(4),
        ];
    }
}
