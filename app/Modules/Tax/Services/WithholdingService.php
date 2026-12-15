<?php

declare(strict_types=1);

namespace App\Modules\Tax\Services;

use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Models\JournalEntryLine;
use App\Modules\Accounting\Support\AccountMappingResolver;
use App\Modules\Business\Models\Business;
use App\Modules\Tax\Models\WithholdingDeduction;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/**
 * The withholding balances and the quarter summary (F13.2).
 * The GL is the source of truth: the receivable balance is
 * the Dr − Cr balance of `withholding_tax_receivable`, the
 * payable balance the Cr − Dr balance of
 * `withholding_tax_payable` (the F11 trial-balance pattern —
 * posted entries only, all time). The deduction rows carry
 * the lifecycle (pending / remitted / claimed / reversed).
 */
final class WithholdingService
{
    public function receivableBalance(Business $business): BigDecimal
    {
        return $this->accountBalance($business, 'withholding_tax_receivable', 'debit');
    }

    public function payableBalance(Business $business): BigDecimal
    {
        return $this->accountBalance($business, 'withholding_tax_payable', 'credit');
    }

    /**
     * @return array{receivable: string, payable: string, pending_receivable: string, pending_payable: string}
     */
    public function summary(Business $business): array
    {
        $pendingReceivable = WithholdingDeduction::query()
            ->where('business_id', $business->getKey())
            ->where('direction', WithholdingDeduction::DIRECTION_RECEIVABLE)
            ->where('status', WithholdingDeduction::STATUS_PENDING)
            ->sum('withheld_amount');

        $pendingPayable = WithholdingDeduction::query()
            ->where('business_id', $business->getKey())
            ->where('direction', WithholdingDeduction::DIRECTION_PAYABLE)
            ->where('status', WithholdingDeduction::STATUS_PENDING)
            ->sum('withheld_amount');

        return [
            'receivable' => (string) $this->receivableBalance($business)->toScale(4),
            'payable' => (string) $this->payableBalance($business)->toScale(4),
            'pending_receivable' => (string) BigDecimal::of($pendingReceivable)->toScale(4),
            'pending_payable' => (string) BigDecimal::of($pendingPayable)->toScale(4),
        ];
    }

    /**
     * @return list<WithholdingDeduction>
     */
    public function pendingForQuarter(Business $business, CarbonImmutable $periodStart, string $direction): array
    {
        return WithholdingDeduction::query()
            ->where('business_id', $business->getKey())
            ->where('direction', $direction)
            ->where('status', WithholdingDeduction::STATUS_PENDING)
            ->whereDate('period_start', $periodStart->format('Y-m-d'))
            ->orderBy('id')
            ->get()
            ->all();
    }

    private function accountBalance(Business $business, string $role, string $side): BigDecimal
    {
        $account = AccountMappingResolver::accountFor($business, $role);

        if ($account === null) {
            return BigDecimal::zero();
        }

        $rows = JournalEntryLine::query()
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_entry_lines.journal_entry_id')
            ->where('journal_entries.business_id', $business->getKey())
            ->whereIn('journal_entries.status', [JournalEntry::STATUS_POSTED, JournalEntry::STATUS_REVERSED])
            ->where('journal_entry_lines.gl_account_id', $account->getKey())
            ->selectRaw('SUM(base_debit) as debit, SUM(base_credit) as credit')
            ->first();

        if ($rows === null) {
            return BigDecimal::zero();
        }

        $debit = BigDecimal::of($rows->debit ?? '0');
        $credit = BigDecimal::of($rows->credit ?? '0');

        return $side === 'debit' ? $debit->minus($credit) : $credit->minus($debit);
    }
}
