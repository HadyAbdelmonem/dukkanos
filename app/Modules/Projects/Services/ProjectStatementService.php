<?php

declare(strict_types=1);

namespace App\Modules\Projects\Services;

use App\Modules\Accounting\Models\JournalEntryLine;
use App\Modules\Accounting\Support\AccountMappingResolver;
use App\Modules\Business\Models\Expense;
use App\Modules\Payments\Models\PaymentAllocation;
use App\Modules\Projects\Models\Project;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesReturn;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Project statement + profitability (F15.2 D5), all in the base
 * currency. Billed = posted invoice totals; returns = posted
 * return totals; received = active allocations to those
 * invoices (derived — payments never carry a project_id, D2);
 * expenses = posted (non-cancelled) project expenses; COGS =
 * the net COGS journal lines on the project's invoice journals
 * minus the COGS reversal on its return journals, read from
 * the GL so the profit reconciles with the ledger. Profit =
 * (billed − returns) − COGS − expenses. Received is
 * informational only and NEVER enters the profit.
 *
 * @phpstan-type Statement array{billed: string, returns: string, net_billed: string, received: string, expenses: string, cogs: string, profit: string, currency: string}
 */
final class ProjectStatementService
{
    /** @return Statement */
    public function statement(Project $project): array
    {
        $projectId = (int) $project->getKey();
        $business = $project->business;
        $currency = $business !== null && $business->settings !== null && $business->settings->currency !== ''
            ? (string) $business->settings->currency
            : 'EGP';

        $billed = BigDecimal::zero();
        $invoiceIds = [];

        $invoices = SalesInvoice::query()
            ->where('project_id', $projectId)
            ->where('status', SalesInvoice::STATUS_POSTED)
            ->get(['id', 'total_amount', 'exchange_rate']);

        foreach ($invoices as $invoice) {
            $invoiceIds[] = (int) $invoice->getKey();
            $billed = $billed->plus($this->toBase((string) $invoice->total_amount, (string) $invoice->exchange_rate));
        }

        $returns = BigDecimal::zero();
        $returnIds = [];

        $salesReturns = SalesReturn::query()
            ->where('project_id', $projectId)
            ->where('status', SalesReturn::STATUS_POSTED)
            ->get(['id', 'sales_invoice_id', 'total_amount']);

        $ratesByInvoice = SalesInvoice::query()
            ->whereIn('id', $salesReturns->pluck('sales_invoice_id')->filter()->all())
            ->pluck('exchange_rate', 'id');

        foreach ($salesReturns as $salesReturn) {
            $returnIds[] = (int) $salesReturn->getKey();
            $rate = $salesReturn->sales_invoice_id !== null
                ? (string) ($ratesByInvoice[(int) $salesReturn->sales_invoice_id] ?? '1')
                : '1';
            $returns = $returns->plus($this->toBase((string) $salesReturn->total_amount, $rate));
        }

        $received = BigDecimal::zero();

        if ($invoiceIds !== []) {
            $rates = SalesInvoice::query()
                ->whereIn('id', $invoiceIds)
                ->pluck('exchange_rate', 'id');

            $allocations = PaymentAllocation::query()
                ->where('allocatable_type', 'sales_invoice')
                ->whereIn('allocatable_id', $invoiceIds)
                ->where('status', PaymentAllocation::STATUS_ACTIVE)
                ->get(['allocatable_id', 'allocated_amount']);

            foreach ($allocations as $allocation) {
                $rate = (string) ($rates[(int) $allocation->allocatable_id] ?? '1');
                $received = $received->plus($this->toBase((string) $allocation->allocated_amount, $rate));
            }
        }

        $expenses = BigDecimal::zero();

        $expenseRows = Expense::query()
            ->where('project_id', $projectId)
            ->where('status', '!=', Expense::STATUS_CANCELLED)
            ->get(['total_amount']);

        foreach ($expenseRows as $expense) {
            $expenses = $expenses->plus(BigDecimal::of((string) $expense->total_amount));
        }

        $cogs = $this->netCogs($project, $invoiceIds, $returnIds);
        $netBilled = $billed->minus($returns);
        $profit = $netBilled->minus($cogs)->minus($expenses);

        $scale = fn (BigDecimal $value): string => (string) $value->toScale(4, RoundingMode::HalfUp);

        return [
            'billed' => $scale($billed),
            'returns' => $scale($returns),
            'net_billed' => $scale($netBilled),
            'received' => $scale($received),
            'expenses' => $scale($expenses),
            'cogs' => $scale($cogs),
            'profit' => $scale($profit),
            'currency' => $currency,
        ];
    }

    /**
     * Net COGS from the GL: Σ(debit − credit) on the COGS account
     * for the project's invoice journals, plus the same for its
     * return journals (a return posts Cr COGS, so its lines are
     * negative here and reduce the net).
     *
     * @param  list<int>  $invoiceIds
     * @param  list<int>  $returnIds
     */
    private function netCogs(Project $project, array $invoiceIds, array $returnIds): BigDecimal
    {
        $business = $project->business;

        if ($business === null) {
            return BigDecimal::zero();
        }

        $account = AccountMappingResolver::accountFor($business, 'cogs');

        if ($account === null) {
            return BigDecimal::zero();
        }

        $total = BigDecimal::zero();

        foreach ([
            ['sales_invoice', $invoiceIds],
            ['sales_return', $returnIds],
        ] as [$sourceType, $ids]) {
            if ($ids === []) {
                continue;
            }

            $rows = JournalEntryLine::query()
                ->join('journal_entries', 'journal_entries.id', '=', 'journal_entry_lines.journal_entry_id')
                ->where('journal_entries.business_id', (int) $business->getKey())
                ->where('journal_entries.source_type', $sourceType)
                ->whereIn('journal_entries.source_id', $ids)
                ->where('journal_entry_lines.gl_account_id', (int) $account->getKey())
                ->selectRaw('SUM(debit) as debit_sum, SUM(credit) as credit_sum')
                ->first();

            if ($rows === null) {
                continue;
            }

            $total = $total
                ->plus(BigDecimal::of((string) ($rows->debit_sum ?? '0')))
                ->minus(BigDecimal::of((string) ($rows->credit_sum ?? '0')));
        }

        return $total;
    }

    private function toBase(string $amount, string $rate): BigDecimal
    {
        return BigDecimal::of($amount)
            ->multipliedBy(BigDecimal::of($rate))
            ->toScale(4, RoundingMode::HalfUp);
    }
}
