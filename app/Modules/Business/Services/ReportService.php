<?php

declare(strict_types=1);

namespace App\Modules\Business\Services;

use App\Models\AuditLog;
use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Models\JournalEntryLine;
use App\Modules\Accounting\Services\FinancialStatementService;
use App\Modules\Accounting\Support\AccountMappingResolver;
use App\Modules\Business\Models\ApprovalRequest;
use App\Modules\Business\Models\BankStatementItem;
use App\Modules\Business\Models\Branch;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Business\Models\BusinessSettings;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\CashAccountMovement;
use App\Modules\Business\Models\CashSession;
use App\Modules\Business\Models\Cheque;
use App\Modules\Business\Models\ChequeAllocation;
use App\Modules\Business\Models\DayClose;
use App\Modules\Business\Models\DayCloseLine;
use App\Modules\Business\Models\Expense;
use App\Modules\Business\Support\ReportRegistry;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\PriceHistory;
use App\Modules\Catalog\Models\PriceList;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductPrice;
use App\Modules\Consignment\Models\ConsignmentReceipt;
use App\Modules\Consignment\Models\ConsignmentReceiptLine;
use App\Modules\Identity\Models\User;
use App\Modules\Installments\Models\InstallmentPlan;
use App\Modules\Installments\Models\InstallmentRow;
use App\Modules\Installments\Services\InstallmentStatusService;
use App\Modules\Inventory\Models\StockAdjustment;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\StockCostAdjustment;
use App\Modules\Inventory\Models\StockCostCorrection;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Parties\Models\Customer;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Payments\Models\InternalTransfer;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentAllocation;
use App\Modules\Payments\Models\PaymentMethod;
use App\Modules\Payments\Models\PaymentSplit;
use App\Modules\Payments\Support\AllocatableDocumentRegistry;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Purchasing\Models\PurchaseInvoiceLine;
use App\Modules\Purchasing\Models\PurchaseReturn;
use App\Modules\Sales\Models\Quotation;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesInvoiceLine;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Models\SalesReturn;
use App\Modules\Sales\Models\SalesReturnLine;
use App\Modules\Sales\Models\Warranty;
use App\Modules\Sales\Models\WarrantyClaim;
use App\Modules\Sales\Services\LastSalePriceService;
use App\Modules\Sales\Services\PriceApprovalService;
use App\Modules\Sales\Services\SalesProfitService;
use App\Modules\Tax\Services\TaxReportService;
use App\Shared\Tenancy\TenantScope;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * The F10.2 report library runners. Read-only over the existing
 * ledgers: every total reconciles with its source (the gate).
 * Periods are Africa/Cairo days (same rule as F10.1); money is
 * 4dp, quantities 3dp, converted at each document's stored
 * exchange rate. Profit/cost output is the caller's
 * responsibility to gate — run() strips it when the viewer
 * lacks sales.view_profit (plan D10).
 */
/**
 * @phpstan-type ReportResult array{columns: list<array{key: string, label: string}>, rows: list<array<string, mixed>>, totals: array<string, string|null>, note: string|null}
 * @phpstan-type MoneyGroup array{label: string, total: BigDecimal, count: int}
 */
final class ReportService
{
    public function __construct(
        private readonly DayCloseService $dayCloses,
        private readonly SalesProfitService $profits,
        private readonly LastSalePriceService $lastPrices,
        private readonly PermissionService $permissions,
        private readonly FinancialStatementService $statements,
        private readonly TaxReportService $tax,
        private readonly InstallmentStatusService $installments,
    ) {}

    /** Max rows shipped to the screen; totals still cover every row. Exports pass $capRows=false. */
    public const MAX_SCREEN_ROWS = 1000;

    /**
     * @return array{id: string, basis: string, currency: string, from: string, to: string, branch_id: int|null, columns: list<array{key: string, label: string}>, rows: list<array<string, mixed>>, totals: array<string, string>, note: string|null, rows_total?: int, rows_truncated?: bool}
     */
    public function run(Business $business, string $reportId, string $from, string $to, ?int $branchId, User $viewer, ?int $accountId = null, bool $capRows = true): array
    {
        $definition = ReportRegistry::find($reportId);

        if ($definition === null || $definition['kind'] !== 'runner') {
            throw new InvalidArgumentException("Unknown report: {$reportId}");
        }

        [$start, $end] = $this->rangeBounds($business, $from, $to);
        $canProfit = $this->permissions->userCan($viewer, $business, 'sales.view_profit');

        $result = match ($reportId) {
            'sales_summary' => $this->salesSummary($business, $start, $end, $branchId),
            'sales_by_branch' => $this->salesByBranch($business, $start, $end),
            'sales_by_cashier' => $this->salesByCashier($business, $start, $end, $branchId),
            'sales_by_poster' => $this->salesByPoster($business, $start, $end, $branchId),
            'purchases_by_user' => $this->documentsByUser($business, $start, $end, $branchId, PurchaseInvoice::class, ['posted'], 'posted_at', 'total_amount', 'posted_by', true),
            'quotations_by_user' => $this->documentsByUser($business, $start, $end, $branchId, Quotation::class, ['sent', 'accepted', 'expired', 'rejected'], 'created_at', 'total_amount', 'posted_by', true),
            'sales_orders_by_user' => $this->documentsByUser($business, $start, $end, $branchId, SalesOrder::class, ['confirmed', 'partially_fulfilled', 'fulfilled'], 'created_at', 'total_amount', 'posted_by', true),
            'sales_returns_by_user' => $this->documentsByUser($business, $start, $end, $branchId, SalesReturn::class, ['posted'], 'created_at', 'total_amount', 'posted_by', true),
            'purchase_returns_by_user' => $this->documentsByUser($business, $start, $end, $branchId, PurchaseReturn::class, ['posted'], 'created_at', 'total_amount', 'posted_by', false),
            'expenses_by_user' => $this->documentsByUser($business, $start, $end, $branchId, Expense::class, ['unpaid', 'partially_paid', 'paid'], 'incurred_at', 'total_amount', 'posted_by', true),
            'stock_adjustments_by_user' => $this->documentsByUser($business, $start, $end, $branchId, StockAdjustment::class, ['posted', 'reversed'], 'created_at', 'value', 'posted_by', false),
            'journal_by_user' => $this->journalByUser($business, $start, $end, $branchId),
            'cash_by_user' => $this->cashByUser($business, $start, $end, $branchId, $viewer),
            'transfers_by_user' => $this->documentsByUser($business, $start, $end, $branchId, InternalTransfer::class, ['in_transit', 'completed'], 'created_at', 'amount', 'created_by', true),
            'stock_movements_by_user' => $this->documentsByUser($business, $start, $end, $branchId, StockMovement::class, null, 'created_at', 'base_quantity', 'created_by', false),
            'payments_by_confirmer' => $this->documentsByUser($business, $start, $end, $branchId, Payment::class, ['posted'], 'payment_date', 'total_amount', 'approved_by', true),
            'sales_by_customer' => $this->salesByCustomer($business, $start, $end, $branchId),
            'sales_by_product' => $this->salesByProduct($business, $start, $end, $branchId),
            'sales_by_category' => $this->salesByCategory($business, $start, $end, $branchId),
            'sales_by_payment_method' => $this->salesByPaymentMethod($business, $start, $end, $branchId, $viewer),
            'sales_cash_vs_accrual' => $this->salesCashVsAccrual($business, $start, $end, $branchId, $viewer),
            'profit_by_product' => $this->profitByProduct($business, $start, $end, $branchId),
            'profit_by_invoice' => $this->profitByInvoice($business, $start, $end, $branchId),
            'profit_by_customer' => $this->profitByCustomer($business, $start, $end, $branchId),
            'discounts' => $this->discounts($business, $start, $end, $branchId),
            'returns' => $this->returns($business, $start, $end, $branchId),
            'price_variation' => $this->priceVariation($business, $start, $end, $branchId),
            'purchases_summary' => $this->purchasesSummary($business, $start, $end, $branchId),
            'purchases_by_supplier' => $this->purchasesBySupplier($business, $start, $end, $branchId),
            'purchases_by_product' => $this->purchasesByProduct($business, $start, $end, $branchId),
            'supplier_price_comparison' => $this->supplierPriceComparison($business, $canProfit),
            'inventory_valuation' => $this->inventoryValuation($business, $branchId, $canProfit),
            'slow_movers' => $this->slowMovers($business),
            'abc_analysis' => $this->abcAnalysis($business, $start, $end, $branchId),
            'dead_stock' => $this->deadStock($business),
            'customer_aging' => $this->customerAging($business, $branchId),
            'supplier_aging' => $this->supplierAging($business, $branchId),
            'installment_ageing' => $this->installmentAging($business),
            'consignment_stock' => $this->consignmentStock($business),
            'consignment_due' => $this->consignmentDue($business),
            'destination_breakdown' => $this->destinationBreakdown($business, $start, $end, $branchId, $viewer),
            'receipts_by_cashier' => $this->receiptsByCashier($business, $start, $end, $branchId, $viewer),
            'unallocated_receipts' => $this->unallocatedReceipts($business, $branchId),
            'overpayments' => $this->overpayments($business, $branchId),
            'reversed_payments' => $this->reversedPayments($business, $branchId),
            'duplicate_reference_warnings' => $this->duplicateReferenceWarnings($business, $branchId),
            'variances' => $this->variances($business, $from, $to, $branchId),
            'transfers_in_transit' => $this->transfersInTransit($business, $branchId),
            'dormant_accounts' => $this->dormantAccounts($business),
            'negative_accounts' => $this->negativeAccounts($business, $viewer),
            'warranty_claims' => $this->warrantyClaims($business, $start, $end, $branchId),
            'gl_reconciliation' => $this->glReconciliation($business),
            'unmatched_statement_items' => $this->unmatchedStatementItems($business, $from, $to, $start, $end, $branchId),
            'trial_balance' => $this->statements->trialBalance($business, $start, $end, $branchId, $from, $to),
            'general_ledger' => $this->statements->generalLedger($business, $start, $end, $branchId, $accountId),
            'income_statement' => $this->statements->incomeStatement($business, $start, $end, $branchId),
            'balance_sheet' => $this->statements->balanceSheet($business, $end, $branchId),
            'cash_flow' => $this->statements->cashFlow($business, $start, $end, $branchId),
            'fraud_cancelled_invoices' => $this->fraudCancelledInvoices($business, $start, $end, $branchId),
            'fraud_discounts_by_cashier' => $this->fraudDiscountsByCashier($business, $start, $end, $branchId),
            'fraud_price_overrides' => $this->fraudPriceOverrides($business, $start, $end, $branchId),
            'fraud_below_cost_sales' => $this->fraudBelowCostSales($business, $start, $end, $branchId),
            'fraud_returns_without_invoice' => $this->fraudReturnsWithoutInvoice($business, $start, $end, $branchId),
            'fraud_after_hours' => $this->fraudAfterHours($business, $start, $end, $branchId),
            'fraud_cash_variances' => $this->fraudCashVariances($business, $start, $end, $branchId),
            'fraud_reversals_after_close' => $this->fraudReversalsAfterClose($business, $start, $end),
            'fraud_outside_session' => $this->fraudOutsideSession($business, $start, $end, $branchId),
            'fraud_manual_stock_adjustments' => $this->fraudManualStockAdjustments($business, $start, $end, $branchId),
            'fraud_price_cost_edits' => $this->fraudPriceCostEdits($business, $start, $end),
            'fraud_archived_products' => $this->fraudArchivedProducts($business, $start, $end),
            'fraud_failed_logins' => $this->fraudFailedLogins($business, $start, $end),
            'fraud_suspicion_scores' => $this->fraudSuspicionScores($business, $start, $end, $branchId, $canProfit),
            // Tax reports (F13.5): gated on `tax.manage` by
            // the registry flag and the export controller —
            // never on `reports.view`.
            'tax_vat_return' => $this->tax->vatReturn($business, $start, $end),
            'tax_form_41' => $this->tax->form41($business, $start, $end),
            'tax_stamp_duty' => $this->tax->stampDuty($business, $start, $end),
            default => throw new InvalidArgumentException("Unknown report: {$reportId}"),
        };

        // Unbounded reports: cap screen rows server-side (the UI
        // paginates client-side over what it receives). Totals
        // were computed over the full set before this cap.
        if ($capRows && count($result['rows']) > self::MAX_SCREEN_ROWS) {
            $totalRows = count($result['rows']);
            $result['rows'] = array_slice($result['rows'], 0, self::MAX_SCREEN_ROWS);
            $result['rows_total'] = $totalRows;
            $result['rows_truncated'] = true;
            $truncationNote = trans('reports.rows_truncated', ['shown' => self::MAX_SCREEN_ROWS, 'total' => $totalRows]);
            $existingNote = $result['note'] ?? null;
            $result['note'] = $existingNote !== null && $existingNote !== ''
                ? $existingNote.' '.$truncationNote
                : $truncationNote;
        }

        return array_merge([
            'id' => $reportId,
            'basis' => $definition['basis'],
            'currency' => $business->settings->currency ?? 'EGP',
            'from' => $from,
            'to' => $to,
            'branch_id' => $branchId,
            'note' => null,
        ], $result);
    }

    // -- Shared helpers ------------------------------------------------

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    private function rangeBounds(Business $business, string $from, string $to): array
    {
        [$start] = $this->dayCloses->dayBounds($business, $from);
        [, $end] = $this->dayCloses->dayBounds($business, $to);

        return [$start, $end];
    }

    private function str(BigDecimal $value): string
    {
        return (string) $value->toScale(4, RoundingMode::HalfUp);
    }

    private function qty(BigDecimal $value): string
    {
        return (string) $value->toScale(3, RoundingMode::HalfUp);
    }

    /**
     * @param  list<string>  $keys
     * @return list<array{key: string, label: string}>
     */
    private function columns(array $keys): array
    {
        return array_map(fn (string $key): array => [
            'key' => $key,
            'label' => (string) trans('reports.col_'.$key),
        ], $keys);
    }

    /** @return Collection<int, SalesInvoice> */
    private function postedInvoices(Business $business, CarbonImmutable $start, CarbonImmutable $end, ?int $branchId): Collection
    {
        $query = SalesInvoice::query()
            ->where('business_id', $business->getKey())
            ->where('status', SalesInvoice::STATUS_POSTED)
            ->where('posted_at', '>=', $start)
            ->where('posted_at', '<', $end);

        if ($branchId !== null) {
            $query->where('branch_id', $branchId);
        }

        return $query->orderBy('id')->get();
    }

    /** @return Collection<int, SalesReturn> */
    private function postedReturns(Business $business, CarbonImmutable $start, CarbonImmutable $end, ?int $branchId): Collection
    {
        $query = SalesReturn::query()
            ->where('business_id', $business->getKey())
            ->where('status', SalesReturn::STATUS_POSTED)
            ->where('created_at', '>=', $start)
            ->where('created_at', '<', $end);

        if ($branchId !== null) {
            $query->where('branch_id', $branchId);
        }

        return $query->orderBy('id')->get();
    }

    /** @return Collection<int, PurchaseInvoice> */
    private function postedPurchases(Business $business, CarbonImmutable $start, CarbonImmutable $end, ?int $branchId): Collection
    {
        $query = PurchaseInvoice::query()
            ->where('business_id', $business->getKey())
            ->where('status', PurchaseInvoice::STATUS_POSTED)
            ->where('posted_at', '>=', $start)
            ->where('posted_at', '<', $end);

        if ($branchId !== null) {
            $query->where('branch_id', $branchId);
        }

        return $query->orderBy('id')->get();
    }

    /**
     * @param  list<int>  $visibleIds
     * @return Collection<int, CashAccountMovement>
     */
    private function periodMovements(Business $business, CarbonImmutable $start, CarbonImmutable $end, ?int $branchId, array $visibleIds): Collection
    {
        $query = CashAccountMovement::query()
            ->where('business_id', $business->getKey())
            ->whereIn('cash_account_id', $visibleIds)
            ->whereIn('posting_status', [CashAccountMovement::STATUS_POSTED, CashAccountMovement::STATUS_REVERSED])
            ->where('transaction_at', '>=', $start)
            ->where('transaction_at', '<', $end);

        if ($branchId !== null) {
            $query->where('branch_id', $branchId);
        }

        return $query->orderBy('id')->get();
    }

    /** @return list<int> */
    private function visibleAccountIds(Business $business, User $viewer): array
    {
        /** @var Collection<int, CashAccount> $accounts */
        $accounts = CashAccount::query()->where('business_id', $business->getKey())->orderBy('id')->get();

        $ids = [];
        foreach ($accounts as $account) {
            if ($this->permissions->userCan($viewer, $business, 'cash_account.view', branchId: $account->branch_id, cashAccountId: $account->getKey())) {
                $ids[] = (int) $account->getKey();
            }
        }

        return $ids;
    }

    private function canViewBalance(Business $business, User $viewer, CashAccount $account): bool
    {
        return $this->permissions->userCan($viewer, $business, 'cash_account.view_balances', branchId: $account->branch_id, cashAccountId: $account->getKey());
    }

    /**
     * Sum one money column over models, converting each row at its
     * stored exchange rate (1 for EGP).
     *
     * @param  iterable<int, mixed>  $rows
     */
    private function sumConverted(iterable $rows, string $amountColumn, string $rateColumn = 'exchange_rate'): BigDecimal
    {
        $total = BigDecimal::zero();
        foreach ($rows as $row) {
            $total = $total->plus(BigDecimal::of((string) $row->{$amountColumn})->multipliedBy(BigDecimal::of((string) $row->{$rateColumn})));
        }

        return $total->toScale(4, RoundingMode::HalfUp);
    }

    /** @param  iterable<int, mixed>  $rows */
    private function sumAmounts(iterable $rows, string $column): BigDecimal
    {
        $total = BigDecimal::zero();
        foreach ($rows as $row) {
            $total = $total->plus(BigDecimal::of((string) $row->{$column}));
        }

        return $total->toScale(4, RoundingMode::HalfUp);
    }

    /**
     * @param  iterable<int, SalesInvoice|PurchaseInvoice>  $invoices
     */
    private function sumOutstanding(iterable $invoices): BigDecimal
    {
        $total = BigDecimal::zero();
        foreach ($invoices as $invoice) {
            $total = $total->plus(BigDecimal::of($invoice->outstandingAmount())->multipliedBy(BigDecimal::of((string) $invoice->exchange_rate)));
        }

        return $total->toScale(4, RoundingMode::HalfUp);
    }

    private function invoiceUrl(Business $business, SalesInvoice $invoice): string
    {
        return '/businesses/'.$business->getKey().'/sales/invoices/'.$invoice->getKey();
    }

    private function purchaseUrl(Business $business, PurchaseInvoice $invoice): string
    {
        return '/businesses/'.$business->getKey().'/purchasing/invoices/'.$invoice->getKey();
    }

    // -- Sales ---------------------------------------------------------

    /** @return ReportResult */
    private function salesSummary(Business $business, CarbonImmutable $start, CarbonImmutable $end, ?int $branchId): array
    {
        $invoices = $this->postedInvoices($business, $start, $end, $branchId);
        $returns = $this->postedReturns($business, $start, $end, $branchId);

        $gross = $this->sumConverted($invoices, 'total_amount', 'exchange_rate');
        $refunds = $this->sumAmounts($returns, 'total_amount');
        $net = $gross->minus($refunds)->toScale(4, RoundingMode::HalfUp);
        $count = $invoices->count();
        $average = $count === 0
            ? BigDecimal::zero()
            : $net->dividedBy((string) $count, 4, RoundingMode::HalfUp);

        return [
            'columns' => $this->columns(['metric', 'value']),
            'rows' => [
                ['metric' => (string) trans('reports.metric_net_sales'), 'value' => $this->str($net)],
                ['metric' => (string) trans('reports.metric_invoice_count'), 'value' => (string) $count],
                ['metric' => (string) trans('reports.metric_average_invoice'), 'value' => $this->str($average)],
                ['metric' => (string) trans('reports.metric_gross_sales'), 'value' => $this->str($gross)],
                ['metric' => (string) trans('reports.metric_refunds'), 'value' => $this->str($refunds)],
            ],
            'totals' => ['net_sales' => $this->str($net)],
            'note' => (string) trans('reports.note_accrual'),
        ];
    }

    /**
     * Accrual vs cash for the same period (F10.3, E10.2).
     * Identity, all in base currency:
     * collections = net sales − unpaid + pre-period
     * collections + advances. The cash side counts receipt
     * movements only — an unpaid credit sale contributes
     * nothing to it. Cash refunds are a memo row, excluded
     * from collections. The bridge is exact when allocations
     * settle inside the period (plan D4).
     *
     * @return ReportResult
     */
    private function salesCashVsAccrual(Business $business, CarbonImmutable $start, CarbonImmutable $end, ?int $branchId, User $viewer): array
    {
        $invoices = $this->postedInvoices($business, $start, $end, $branchId);
        $returns = $this->postedReturns($business, $start, $end, $branchId);
        $gross = $this->sumConverted($invoices, 'total_amount', 'exchange_rate');
        $refunds = $this->sumAmounts($returns, 'total_amount');
        $netSales = $gross->minus($refunds)->toScale(4, RoundingMode::HalfUp);

        $visibleIds = $this->visibleAccountIds($business, $viewer);
        $movements = $this->periodMovements($business, $start, $end, $branchId, $visibleIds);
        $collections = BigDecimal::zero();
        $refundsPaid = BigDecimal::zero();
        foreach ($movements as $movement) {
            $amount = BigDecimal::of((string) $movement->signed_amount);
            if (in_array($movement->movement_type, ['customer_collection', 'customer_advance'], true)) {
                $collections = $collections->plus($amount);
            } elseif ($movement->movement_type === 'customer_refund') {
                $refundsPaid = $refundsPaid->plus($amount->abs());
            }
        }
        $collections = $collections->toScale(4, RoundingMode::HalfUp);
        $refundsPaid = $refundsPaid->toScale(4, RoundingMode::HalfUp);

        // Unpaid: what the period's own invoices still owe.
        $unpaid = $this->sumOutstanding($invoices);

        // Cheque settlements: a cheque settles the invoice
        // without moving cash, so it is subtracted from the
        // bridge (plan D4).
        $periodIds = $invoices->map(fn (SalesInvoice $invoice): string => (string) $invoice->getKey())->all();
        $chequeSettlements = $this->chequeAllocationsTotal($start, $end, $periodIds);

        // Collections of invoices posted before the period.
        $preIds = SalesInvoice::query()
            ->where('business_id', $business->getKey())
            ->where('status', SalesInvoice::STATUS_POSTED)
            ->where('posted_at', '<', $start)
            ->when($branchId !== null, fn ($query) => $query->where('branch_id', $branchId))
            ->pluck('id')
            ->map(fn ($id): string => (string) $id)
            ->all();
        $preCollections = $this->allocationsTotal($start, $end, $preIds);

        // Advances received in the period: receipts created
        // here, total minus what they allocated inside it.
        $advances = $this->periodAdvances($business, $start, $end, $branchId);

        $negatedUnpaid = BigDecimal::zero()->minus($unpaid)->toScale(4, RoundingMode::HalfUp);
        $negatedCheques = BigDecimal::zero()->minus($chequeSettlements)->toScale(4, RoundingMode::HalfUp);

        return [
            'columns' => $this->columns(['item', 'amount']),
            'rows' => [
                ['item' => (string) trans('reports.row_accrual_net_sales'), 'amount' => $this->str($netSales)],
                ['item' => (string) trans('reports.row_unpaid'), 'amount' => $this->str($negatedUnpaid)],
                ['item' => (string) trans('reports.row_cheque_settlements'), 'amount' => $this->str($negatedCheques)],
                ['item' => (string) trans('reports.row_pre_period_collections'), 'amount' => $this->str($preCollections)],
                ['item' => (string) trans('reports.row_advances'), 'amount' => $this->str($advances)],
                ['item' => (string) trans('reports.row_cash_collections'), 'amount' => $this->str($collections)],
                ['item' => (string) trans('reports.row_cash_refunds_memo'), 'amount' => $this->str($refundsPaid)],
            ],
            'totals' => ['collections' => $this->str($collections)],
            'note' => (string) trans('reports.note_cash_vs_accrual'),
        ];
    }

    /**
     * Active allocations created in the period on the given
     * sales invoices, converted at each payment's stored rate.
     *
     * @param  list<string>  $invoiceIds
     */
    private function allocationsTotal(CarbonImmutable $start, CarbonImmutable $end, array $invoiceIds): BigDecimal
    {
        if ($invoiceIds === []) {
            return BigDecimal::zero();
        }

        /** @var Collection<int, PaymentAllocation> $allocations */
        $allocations = PaymentAllocation::query()
            ->where('status', PaymentAllocation::STATUS_ACTIVE)
            ->where('allocatable_type', 'sales_invoice')
            ->whereIn('allocatable_id', $invoiceIds)
            ->where('created_at', '>=', $start)
            ->where('created_at', '<', $end)
            ->get();

        $paymentIds = $allocations->map(fn (PaymentAllocation $allocation): int => (int) $allocation->payment_id)->unique()->values()->all();
        /** @var Collection<int, Payment> $payments */
        $payments = $paymentIds === []
            ? new Collection([])
            : Payment::query()->whereIn('id', $paymentIds)->get()->keyBy('id');

        $total = BigDecimal::zero();
        foreach ($allocations as $allocation) {
            $payment = $payments->get((int) $allocation->payment_id);
            $rate = $payment === null ? '1' : (string) $payment->exchange_rate;
            $total = $total->plus(BigDecimal::of((string) $allocation->allocated_amount)->multipliedBy(BigDecimal::of($rate)));
        }

        return $total->toScale(4, RoundingMode::HalfUp);
    }

    /**
     * Active cheque allocations created in the period on the
     * given sales invoices (cheques carry no exchange rate
     * in v1 — amounts are account-currency, like movements).
     *
     * @param  list<string>  $invoiceIds
     */
    private function chequeAllocationsTotal(CarbonImmutable $start, CarbonImmutable $end, array $invoiceIds): BigDecimal
    {
        if ($invoiceIds === []) {
            return BigDecimal::zero();
        }

        /** @var Collection<int, ChequeAllocation> $allocations */
        $allocations = ChequeAllocation::query()
            ->where('status', ChequeAllocation::STATUS_ACTIVE)
            ->where('allocatable_type', 'sales_invoice')
            ->whereIn('allocatable_id', $invoiceIds)
            ->where('created_at', '>=', $start)
            ->where('created_at', '<', $end)
            ->get();

        return $this->sumAmounts($allocations, 'allocated_amount');
    }

    private function periodAdvances(Business $business, CarbonImmutable $start, CarbonImmutable $end, ?int $branchId): BigDecimal
    {
        $query = Payment::query()
            ->where('business_id', $business->getKey())
            ->where('party_type', 'customer')
            ->where('payment_type', Payment::TYPE_RECEIPT)
            ->where('status', Payment::STATUS_POSTED)
            ->where('created_at', '>=', $start)
            ->where('created_at', '<', $end);

        if ($branchId !== null) {
            $query->where('branch_id', $branchId);
        }

        /** @var Collection<int, Payment> $receipts */
        $receipts = $query->orderBy('id')->get();

        if ($receipts->isEmpty()) {
            return BigDecimal::zero();
        }

        $ids = $receipts->map(fn (Payment $receipt): int => (int) $receipt->getKey())->all();
        /** @var Collection<int, PaymentAllocation> $allocations */
        $allocations = PaymentAllocation::query()
            ->whereIn('payment_id', $ids)
            ->where('status', PaymentAllocation::STATUS_ACTIVE)
            ->where('created_at', '>=', $start)
            ->where('created_at', '<', $end)
            ->get();

        /** @var array<int, BigDecimal> $allocatedByPayment */
        $allocatedByPayment = [];
        foreach ($allocations as $allocation) {
            $key = (int) $allocation->payment_id;
            $allocatedByPayment[$key] = ($allocatedByPayment[$key] ?? BigDecimal::zero())
                ->plus(BigDecimal::of((string) $allocation->allocated_amount));
        }

        $total = BigDecimal::zero();
        foreach ($receipts as $receipt) {
            $allocated = $allocatedByPayment[(int) $receipt->getKey()] ?? BigDecimal::zero();
            $unapplied = BigDecimal::of((string) $receipt->total_amount)
                ->minus($allocated)
                ->multipliedBy(BigDecimal::of((string) $receipt->exchange_rate));
            $total = $total->plus($unapplied);
        }

        return $total->toScale(4, RoundingMode::HalfUp);
    }

    /** @return ReportResult */
    private function salesByBranch(Business $business, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $invoices = $this->postedInvoices($business, $start, $end, null);
        $returns = $this->postedReturns($business, $start, $end, null);

        /** @var Collection<int, Branch> $branches */
        $branches = Branch::query()->where('business_id', $business->getKey())->get()->keyBy('id');
        $branchNames = $branches->map(fn ($branch): string => (string) $branch->name_ar)->all();
        $groups = $this->groupMoney(
            $invoices,
            fn (SalesInvoice $inv): string => $inv->branch_id === null ? '0' : (string) $inv->branch_id,
            fn (SalesInvoice $inv): string => $inv->branch_id === null ? '—' : ($branchNames[(int) $inv->branch_id] ?? (string) $inv->branch_id),
        );
        $returnGroups = $this->groupMoney(
            $returns,
            fn (SalesReturn $ret): string => $ret->branch_id === null ? '0' : (string) $ret->branch_id,
            fn (SalesReturn $ret): string => $ret->branch_id === null ? '—' : ($branchNames[(int) $ret->branch_id] ?? (string) $ret->branch_id),
        );

        $rows = [];
        $netTotal = BigDecimal::zero();
        foreach ($groups as $key => $group) {
            $refunds = $returnGroups[$key]['total'] ?? BigDecimal::zero();
            $net = $group['total']->minus($refunds)->toScale(4, RoundingMode::HalfUp);
            $netTotal = $netTotal->plus($net);
            $rows[] = [
                'name' => $group['label'],
                'invoice_count' => (string) $group['count'],
                'gross_sales' => $this->str($group['total']),
                'refunds' => $this->str($refunds),
                'net_sales' => $this->str($net),
            ];
        }

        return [
            'columns' => $this->columns(['name', 'invoice_count', 'gross_sales', 'refunds', 'net_sales']),
            'rows' => $rows,
            'totals' => ['net_sales' => $this->str($netTotal)],
            'note' => (string) trans('reports.note_accrual'),
        ];
    }

    /**
     * Group models by a stable id (never by display name — two
     * accounts or products may share one), summing total_amount
     * × exchange_rate. The label is display-only.
     *
     * @param  iterable<int, mixed>  $rows
     * @return array<string, MoneyGroup>
     */
    private function groupMoney(iterable $rows, callable $key, callable $label): array
    {
        $groups = [];
        foreach ($rows as $row) {
            $id = (string) $key($row);
            $groups[$id] ??= ['label' => (string) $label($row), 'total' => BigDecimal::zero(), 'count' => 0];
            $groups[$id]['total'] = $groups[$id]['total']->plus(
                BigDecimal::of((string) $row->total_amount)->multipliedBy(BigDecimal::of((string) ($row->exchange_rate ?? '1')))
            );
            $groups[$id]['count']++;
        }
        foreach ($groups as $id => $group) {
            $groups[$id]['total'] = $group['total']->toScale(4, RoundingMode::HalfUp);
        }

        return $groups;
    }

    /** @return ReportResult */
    private function salesByCashier(Business $business, CarbonImmutable $start, CarbonImmutable $end, ?int $branchId): array
    {
        $invoices = $this->postedInvoices($business, $start, $end, $branchId);
        $names = $this->userNames($invoices->map(fn (SalesInvoice $inv): ?int => $inv->created_by)->filter()->unique()->values()->all());
        $groups = $this->groupMoney(
            $invoices,
            fn (SalesInvoice $inv): string => (string) ($inv->created_by ?? 0),
            fn (SalesInvoice $inv): string => $names[(int) $inv->created_by] ?? '—',
        );

        // Phase 20 (F20.6): the column this report reads is named
        // in the header and the note — created_by, the drafter.
        return $this->simpleMoneyRows($groups, 'created_by', $this->attributionNote('created_by'));
    }

    /** @return ReportResult */
    private function salesByPoster(Business $business, CarbonImmutable $start, CarbonImmutable $end, ?int $branchId): array
    {
        $invoices = $this->postedInvoices($business, $start, $end, $branchId);
        $names = $this->userNames($invoices->map(fn (SalesInvoice $inv): ?int => $inv->posted_by)->filter()->unique()->values()->all());
        $groups = $this->groupMoney(
            $invoices,
            fn (SalesInvoice $inv): string => (string) ($inv->posted_by ?? 0),
            fn (SalesInvoice $inv): string => $names[(int) $inv->posted_by] ?? '—',
        );

        return $this->simpleMoneyRows($groups, 'posted_by', $this->attributionNote('posted_by'));
    }

    private function attributionNote(string $column): string
    {
        return trans('attribution.column_note', ['column' => trans('attribution.columns.'.$column)])
            .' '.trans('reports.note_accrual');
    }

    /**
     * Phase 20 (F20.6, Appendix C): one by-user report per document
     * type, grouping by the same attribution column the document
     * screen shows and naming that column in the header and note.
     * The total is the document list total for the same period.
     *
     * @param  class-string<Model>  $model
     * @param  list<string>|null  $statuses
     * @return ReportResult
     */
    private function documentsByUser(Business $business, CarbonImmutable $start, CarbonImmutable $end, ?int $branchId, string $model, ?array $statuses, string $dateColumn, string $amountColumn, string $attributionColumn, bool $hasBranch): array
    {
        $query = $model::query()
            ->where('business_id', $business->getKey())
            ->where($dateColumn, '>=', $start)
            ->where($dateColumn, '<', $end)
            ->orderBy('id');

        if ($statuses !== null) {
            $query->whereIn('status', $statuses);
        }
        if ($branchId !== null && $hasBranch) {
            $query->where('branch_id', $branchId);
        }

        $documents = $query->get();
        $names = $this->userNames($documents->map(fn ($doc): ?int => $doc->getAttribute($attributionColumn))->filter()->unique()->values()->all());

        $groups = [];
        foreach ($documents as $document) {
            $userId = $document->getAttribute($attributionColumn);
            $id = (string) ($userId ?? 0);
            $groups[$id] ??= ['label' => $names[(int) $userId] ?? '—', 'total' => BigDecimal::zero(), 'count' => 0];
            $groups[$id]['total'] = $groups[$id]['total']->plus(
                BigDecimal::of((string) $document->getAttribute($amountColumn))
                    ->multipliedBy(BigDecimal::of((string) ($document->getAttribute('exchange_rate') ?? '1')))
            );
            $groups[$id]['count']++;
        }
        foreach ($groups as $id => $group) {
            $groups[$id]['total'] = $group['total']->toScale(4, RoundingMode::HalfUp);
        }

        $labelKey = $attributionColumn === 'approved_by' ? 'confirmed_by' : $attributionColumn;

        return $this->simpleMoneyRows($groups, $labelKey, $this->attributionNote($attributionColumn));
    }

    /** @return ReportResult */
    private function journalByUser(Business $business, CarbonImmutable $start, CarbonImmutable $end, ?int $branchId): array
    {
        $query = JournalEntry::query()
            ->where('business_id', $business->getKey())
            ->whereIn('status', [JournalEntry::STATUS_POSTED, JournalEntry::STATUS_REVERSED])
            ->where('created_at', '>=', $start)
            ->where('created_at', '<', $end)
            ->with('lines:id,journal_entry_id,debit')
            ->orderBy('id');

        if ($branchId !== null) {
            $query->where('branch_id', $branchId);
        }

        $entries = $query->get();
        $names = $this->userNames($entries->map(fn (JournalEntry $entry): ?int => $entry->posted_by)->filter()->unique()->values()->all());

        $groups = [];
        foreach ($entries as $entry) {
            $id = (string) ($entry->posted_by ?? 0);
            $groups[$id] ??= ['label' => $names[(int) $entry->posted_by] ?? '—', 'total' => BigDecimal::zero(), 'count' => 0];
            $debit = BigDecimal::zero();
            foreach ($entry->lines as $line) {
                $debit = $debit->plus(BigDecimal::of((string) $line->debit));
            }
            $groups[$id]['total'] = $groups[$id]['total']->plus(
                $debit->multipliedBy(BigDecimal::of((string) $entry->exchange_rate))
            );
            $groups[$id]['count']++;
        }
        foreach ($groups as $id => $group) {
            $groups[$id]['total'] = $group['total']->toScale(4, RoundingMode::HalfUp);
        }

        return $this->simpleMoneyRows($groups, 'posted_by', $this->attributionNote('posted_by'));
    }

    /** @return ReportResult */
    private function cashByUser(Business $business, CarbonImmutable $start, CarbonImmutable $end, ?int $branchId, User $viewer): array
    {
        $movements = $this->periodMovements($business, $start, $end, $branchId, $this->visibleAccountIds($business, $viewer));
        $names = $this->userNames($movements->map(fn (CashAccountMovement $m): ?int => $m->created_by)->filter()->unique()->values()->all());

        $groups = [];
        foreach ($movements as $movement) {
            $id = (string) ($movement->created_by ?? 0);
            $groups[$id] ??= ['label' => $names[(int) $movement->created_by] ?? '—', 'total' => BigDecimal::zero(), 'count' => 0];
            $groups[$id]['total'] = $groups[$id]['total']->plus(BigDecimal::of((string) $movement->signed_amount));
            $groups[$id]['count']++;
        }
        foreach ($groups as $id => $group) {
            $groups[$id]['total'] = $group['total']->toScale(4, RoundingMode::HalfUp);
        }

        return $this->simpleMoneyRows($groups, 'created_by', trans('attribution.column_note', ['column' => trans('attribution.columns.movement_created_by')]).' '.trans('reports.note_cash'));
    }

    /** @return ReportResult */
    private function salesByCustomer(Business $business, CarbonImmutable $start, CarbonImmutable $end, ?int $branchId): array
    {
        $invoices = $this->postedInvoices($business, $start, $end, $branchId);
        $customers = Customer::query()->where('business_id', $business->getKey())->get()->keyBy('id');
        $customerNames = $customers->map(fn ($customer): string => (string) $customer->name)->all();
        $customerNames = $customers->map(fn ($customer): string => (string) $customer->name)->all();
        $groups = $this->groupMoney(
            $invoices,
            fn (SalesInvoice $inv): string => (string) $inv->customer_id,
            fn (SalesInvoice $inv): string => $customerNames[(int) $inv->customer_id] ?? (string) $inv->customer_id,
        );

        return $this->simpleMoneyRows($groups, 'customer');
    }

    /**
     * @param  array<array-key, MoneyGroup>  $groups
     * @return ReportResult
     */
    private function simpleMoneyRows(array $groups, string $labelKey, ?string $note = null): array
    {
        $rows = [];
        $total = BigDecimal::zero();
        foreach ($groups as $group) {
            $total = $total->plus($group['total']);
            $rows[] = [
                'name' => $group['label'],
                'invoice_count' => (string) $group['count'],
                'net_sales' => $this->str($group['total']),
            ];
        }

        return [
            // Row key stays 'name' for exports; the header names
            // the exact column grouped by (Phase 20, F20.6).
            'columns' => array_merge(
                [['key' => 'name', 'label' => (string) trans('reports.col_'.$labelKey)]],
                $this->columns(['invoice_count', 'net_sales']),
            ),
            'rows' => $rows,
            'totals' => ['net_sales' => $this->str($total)],
            'note' => $note ?? (string) trans('reports.note_accrual'),
        ];
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, string>
     */
    private function userNames(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return User::query()->whereIn('id', $ids)->pluck('name', 'id')->map(fn ($name): string => (string) $name)->all();
    }

    /** @return ReportResult */
    private function salesByProduct(Business $business, CarbonImmutable $start, CarbonImmutable $end, ?int $branchId): array
    {
        $invoices = $this->postedInvoices($business, $start, $end, $branchId);
        $lines = $this->invoiceLines($invoices);
        $products = Product::query()->where('business_id', $business->getKey())->get()->keyBy('id');
        $productNames = $products->map(fn ($product): string => (string) $product->name_ar)->all();

        $groups = [];
        foreach ($lines as $line) {
            $id = (string) $line->product_id;
            $groups[$id] ??= ['label' => $productNames[(int) $line->product_id] ?? (string) $line->product_id, 'value' => BigDecimal::zero(), 'qty' => BigDecimal::zero(), 'count' => 0];
            $groups[$id]['value'] = $groups[$id]['value']->plus(
                BigDecimal::of((string) $line->line_total)->minus(BigDecimal::of((string) $line->tax_amount))
            );
            $groups[$id]['qty'] = $groups[$id]['qty']->plus(BigDecimal::of((string) $line->base_quantity));
            $groups[$id]['count']++;
        }

        $rows = [];
        $total = BigDecimal::zero();
        foreach ($groups as $group) {
            $total = $total->plus($group['value']);
            $rows[] = [
                'name' => $group['label'],
                'quantity' => $this->qty($group['qty']),
                'line_count' => (string) $group['count'],
                'net_sales' => $this->str($group['value']->toScale(4, RoundingMode::HalfUp)),
            ];
        }

        return [
            'columns' => $this->columns(['name', 'quantity', 'line_count', 'net_sales']),
            'rows' => $rows,
            'totals' => ['net_sales' => $this->str($total)],
            'note' => (string) trans('reports.note_accrual'),
        ];
    }

    /** @return ReportResult */
    private function salesByCategory(Business $business, CarbonImmutable $start, CarbonImmutable $end, ?int $branchId): array
    {
        $invoices = $this->postedInvoices($business, $start, $end, $branchId);
        $lines = $this->invoiceLines($invoices);
        $products = Product::query()->where('business_id', $business->getKey())->get()->keyBy('id');
        $productNames = $products->map(fn ($product): string => (string) $product->name_ar)->all();
        $categories = Category::query()->where('business_id', $business->getKey())->get()->keyBy('id');
        $categoryNames = $categories->map(fn ($category): string => (string) $category->name_ar)->all();

        $groups = [];
        foreach ($lines as $line) {
            $product = $products->get((int) $line->product_id);
            $id = $product === null ? '0' : (string) $product->category_id;
            $groups[$id] ??= ['label' => $product === null ? '—' : $categoryNames[(int) $product->category_id] ?? (string) $product->category_id, 'value' => BigDecimal::zero(), 'qty' => BigDecimal::zero()];
            $groups[$id]['value'] = $groups[$id]['value']->plus(
                BigDecimal::of((string) $line->line_total)->minus(BigDecimal::of((string) $line->tax_amount))
            );
            $groups[$id]['qty'] = $groups[$id]['qty']->plus(BigDecimal::of((string) $line->base_quantity));
        }

        $rows = [];
        $total = BigDecimal::zero();
        foreach ($groups as $group) {
            $total = $total->plus($group['value']);
            $rows[] = ['name' => $group['label'], 'quantity' => $this->qty($group['qty']), 'net_sales' => $this->str($group['value']->toScale(4, RoundingMode::HalfUp))];
        }

        return [
            'columns' => $this->columns(['name', 'quantity', 'net_sales']),
            'rows' => $rows,
            'totals' => ['net_sales' => $this->str($total)],
            'note' => (string) trans('reports.note_accrual'),
        ];
    }

    /**
     * @param  Collection<int, SalesInvoice>  $invoices
     * @return Collection<int, SalesInvoiceLine>
     */
    private function invoiceLines(Collection $invoices): Collection
    {
        $ids = $invoices->map(fn (SalesInvoice $inv): int => (int) $inv->getKey())->all();

        if ($ids === []) {
            return new Collection([]);
        }

        return SalesInvoiceLine::query()->whereIn('sales_invoice_id', $ids)->orderBy('id')->get();
    }

    /** @return ReportResult */
    private function salesByPaymentMethod(Business $business, CarbonImmutable $start, CarbonImmutable $end, ?int $branchId, User $viewer): array
    {
        $visibleIds = $this->visibleAccountIds($business, $viewer);
        $movements = $this->periodMovements($business, $start, $end, $branchId, $visibleIds)
            ->whereIn('movement_type', ['customer_collection', 'customer_advance']);

        $methods = PaymentMethod::query()->where('business_id', $business->getKey())->get()->keyBy('id');
        $methodNames = $methods->map(fn ($method): string => (string) $method->name_ar)->all();
        $groups = [];
        foreach ($movements as $movement) {
            $id = (string) $movement->payment_method_id;
            $groups[$id] ??= ['label' => $methodNames[(int) $movement->payment_method_id] ?? (string) $movement->payment_method_id, 'total' => BigDecimal::zero(), 'count' => 0];
            $groups[$id]['total'] = $groups[$id]['total']->plus(BigDecimal::of((string) $movement->signed_amount));
            $groups[$id]['count']++;
        }

        $rows = [];
        $total = BigDecimal::zero();
        foreach ($groups as $group) {
            $total = $total->plus($group['total']);
            $rows[] = ['name' => $group['label'], 'receipt_count' => (string) $group['count'], 'collections' => $this->str($group['total']->toScale(4, RoundingMode::HalfUp))];
        }

        return [
            'columns' => $this->columns(['name', 'receipt_count', 'collections']),
            'rows' => $rows,
            'totals' => ['collections' => $this->str($total)],
            'note' => (string) trans('reports.note_cash'),
        ];
    }

    /** @return ReportResult */
    private function profitByProduct(Business $business, CarbonImmutable $start, CarbonImmutable $end, ?int $branchId): array
    {
        $invoices = $this->postedInvoices($business, $start, $end, $branchId);
        $lines = $this->invoiceLines($invoices);
        $products = Product::query()->where('business_id', $business->getKey())->get()->keyBy('id');
        $productNames = $products->map(fn ($product): string => (string) $product->name_ar)->all();

        $groups = [];
        foreach ($lines as $line) {
            $id = (string) $line->product_id;
            $groups[$id] ??= ['label' => $productNames[(int) $line->product_id] ?? (string) $line->product_id, 'net' => BigDecimal::zero(), 'cost' => BigDecimal::zero()];
            $groups[$id]['net'] = $groups[$id]['net']->plus(BigDecimal::of((string) $line->line_total)->minus(BigDecimal::of((string) $line->tax_amount)));
            $groups[$id]['cost'] = $groups[$id]['cost']->plus(BigDecimal::of((string) $line->cost_snapshot)->multipliedBy(BigDecimal::of((string) $line->base_quantity)));
        }

        // Posted returns reduce revenue and cost per product.
        $returns = $this->postedReturns($business, $start, $end, $branchId);
        $returnIds = $returns->map(fn (SalesReturn $ret): int => (int) $ret->getKey())->all();
        if ($returnIds !== []) {
            $returnLines = SalesReturnLine::query()->whereIn('sales_return_id', $returnIds)->get();
            foreach ($returnLines as $line) {
                $id = (string) $line->product_id;
                $groups[$id] ??= ['label' => $productNames[(int) $line->product_id] ?? (string) $line->product_id, 'net' => BigDecimal::zero(), 'cost' => BigDecimal::zero()];
                $groups[$id]['net'] = $groups[$id]['net']->minus(BigDecimal::of((string) $line->value_amount));
                $groups[$id]['cost'] = $groups[$id]['cost']->minus(BigDecimal::of((string) $line->cost_amount));
            }
        }

        return $this->profitRows($groups);
    }

    /**
     * @param  array<int|string, array{label: string, net: BigDecimal, cost: BigDecimal}>  $groups
     * @return ReportResult
     */
    private function profitRows(array $groups): array
    {
        $rows = [];
        $netTotal = BigDecimal::zero();
        $costTotal = BigDecimal::zero();
        $profitTotal = BigDecimal::zero();
        foreach ($groups as $group) {
            $profit = $group['net']->minus($group['cost'])->toScale(4, RoundingMode::HalfUp);
            $netTotal = $netTotal->plus($group['net']);
            $costTotal = $costTotal->plus($group['cost']);
            $profitTotal = $profitTotal->plus($profit);
            $rows[] = [
                'name' => $group['label'],
                'net_revenue' => $this->str($group['net']->toScale(4, RoundingMode::HalfUp)),
                'cost' => $this->str($group['cost']->toScale(4, RoundingMode::HalfUp)),
                'profit' => $this->str($profit),
                'margin_percent' => $group['net']->isZero() ? null : (string) $profit->dividedBy($group['net'], 2, RoundingMode::HalfUp)->multipliedBy('100')->toScale(2, RoundingMode::HalfUp),
            ];
        }

        return [
            'columns' => $this->columns(['name', 'net_revenue', 'cost', 'profit', 'margin_percent']),
            'rows' => $rows,
            'totals' => ['net_revenue' => $this->str($netTotal), 'cost' => $this->str($costTotal), 'profit' => $this->str($profitTotal)],
            'note' => (string) trans('reports.note_accrual'),
        ];
    }

    /** @return ReportResult */
    private function profitByInvoice(Business $business, CarbonImmutable $start, CarbonImmutable $end, ?int $branchId): array
    {
        $invoices = $this->postedInvoices($business, $start, $end, $branchId);
        $perInvoice = $this->profits->forInvoices($business, $invoices);

        $rows = [];
        $netTotal = BigDecimal::zero();
        $costTotal = BigDecimal::zero();
        $profitTotal = BigDecimal::zero();
        foreach ($invoices as $invoice) {
            $computed = $perInvoice[(int) $invoice->getKey()] ?? null;
            if ($computed === null) {
                continue;
            }
            $netTotal = $netTotal->plus(BigDecimal::of($computed['net_revenue']));
            $costTotal = $costTotal->plus(BigDecimal::of($computed['cost']));
            $profitTotal = $profitTotal->plus(BigDecimal::of($computed['profit']));
            $rows[] = [
                'name' => (string) $invoice->document_number,
                'net_revenue' => $computed['net_revenue'],
                'cost' => $computed['cost'],
                'profit' => $computed['profit'],
                'margin_percent' => $computed['margin_percent'],
                'url' => $this->invoiceUrl($business, $invoice),
            ];
        }

        return [
            'columns' => $this->columns(['name', 'net_revenue', 'cost', 'profit', 'margin_percent']),
            'rows' => $rows,
            'totals' => ['net_revenue' => $this->str($netTotal), 'cost' => $this->str($costTotal), 'profit' => $this->str($profitTotal)],
            'note' => (string) trans('reports.note_accrual'),
        ];
    }

    /** @return ReportResult */
    private function profitByCustomer(Business $business, CarbonImmutable $start, CarbonImmutable $end, ?int $branchId): array
    {
        $invoices = $this->postedInvoices($business, $start, $end, $branchId);
        $perInvoice = $this->profits->forInvoices($business, $invoices);
        $customers = Customer::query()->where('business_id', $business->getKey())->get()->keyBy('id');
        $customerNames = $customers->map(fn ($customer): string => (string) $customer->name)->all();

        $groups = [];
        foreach ($invoices as $invoice) {
            $computed = $perInvoice[(int) $invoice->getKey()] ?? null;
            if ($computed === null) {
                continue;
            }
            $id = (string) $invoice->customer_id;
            $groups[$id] ??= ['label' => $customerNames[(int) $invoice->customer_id] ?? (string) $invoice->customer_id, 'net' => BigDecimal::zero(), 'cost' => BigDecimal::zero()];
            $groups[$id]['net'] = $groups[$id]['net']->plus(BigDecimal::of($computed['net_revenue']));
            $groups[$id]['cost'] = $groups[$id]['cost']->plus(BigDecimal::of($computed['cost']));
        }

        return $this->profitRows($groups);
    }

    /** @return ReportResult */
    private function discounts(Business $business, CarbonImmutable $start, CarbonImmutable $end, ?int $branchId): array
    {
        $invoices = $this->postedInvoices($business, $start, $end, $branchId);
        $lines = $this->invoiceLines($invoices);
        $products = Product::query()->where('business_id', $business->getKey())->get()->keyBy('id');
        $productNames = $products->map(fn ($product): string => (string) $product->name_ar)->all();
        $invoiceById = $invoices->keyBy('id');
        $names = $this->userNames($invoices->map(fn (SalesInvoice $inv): ?int => $inv->created_by)->filter()->unique()->values()->all());

        $rows = [];
        $total = BigDecimal::zero();
        foreach ($lines as $line) {
            $discount = BigDecimal::of((string) $line->discount_amount)->plus(BigDecimal::of((string) $line->allocated_discount_amount));
            if ($discount->isZero()) {
                continue;
            }
            $total = $total->plus($discount);
            $invoice = $invoiceById->get((int) $line->sales_invoice_id);
            $rows[] = [
                'name' => $productNames[(int) $line->product_id] ?? (string) $line->product_id,
                'invoice_number' => $invoice === null ? '—' : (string) $invoice->document_number,
                'cashier' => $invoice === null ? '—' : ($names[(int) $invoice->created_by] ?? '—'),
                'discount_percent' => $this->str(BigDecimal::of((string) $line->discount_percent)),
                'discount_amount' => $this->str($discount->toScale(4, RoundingMode::HalfUp)),
                'url' => $invoice === null ? null : $this->invoiceUrl($business, $invoice),
            ];
        }

        return [
            'columns' => $this->columns(['name', 'invoice_number', 'cashier', 'discount_percent', 'discount_amount']),
            'rows' => $rows,
            'totals' => ['discount_amount' => $this->str($total)],
            'note' => (string) trans('reports.note_accrual'),
        ];
    }

    /** @return ReportResult */
    private function returns(Business $business, CarbonImmutable $start, CarbonImmutable $end, ?int $branchId): array
    {
        $returns = $this->postedReturns($business, $start, $end, $branchId);
        $customers = Customer::query()->where('business_id', $business->getKey())->get()->keyBy('id');
        $customerNames = $customers->map(fn ($customer): string => (string) $customer->name)->all();

        $rows = [];
        $valueTotal = BigDecimal::zero();
        foreach ($returns as $ret) {
            $valueTotal = $valueTotal->plus(BigDecimal::of((string) $ret->total_amount));
            $rows[] = [
                'name' => (string) $ret->document_number,
                'customer' => $customerNames[(int) $ret->customer_id] ?? (string) $ret->customer_id,
                'disposition' => (string) $ret->disposition,
                'settlement' => (string) $ret->settlement,
                'reason' => (string) ($ret->reason ?? '—'),
                'value_amount' => $this->str(BigDecimal::of((string) $ret->total_amount)),
                'url' => '/businesses/'.$business->getKey().'/sales/returns/'.$ret->getKey(),
            ];
        }

        return [
            'columns' => $this->columns(['name', 'customer', 'disposition', 'settlement', 'reason', 'value_amount']),
            'rows' => $rows,
            'totals' => ['value_amount' => $this->str($valueTotal)],
            'note' => (string) trans('reports.note_accrual'),
        ];
    }

    /** @return ReportResult */
    private function priceVariation(Business $business, CarbonImmutable $start, CarbonImmutable $end, ?int $branchId): array
    {
        $invoices = $this->postedInvoices($business, $start, $end, $branchId);
        $lines = $this->invoiceLines($invoices);
        $products = Product::query()->where('business_id', $business->getKey())->get()->keyBy('id');
        $productNames = $products->map(fn ($product): string => (string) $product->name_ar)->all();
        $customers = Customer::query()->where('business_id', $business->getKey())->get()->keyBy('id');
        $customerNames = $customers->map(fn ($customer): string => (string) $customer->name)->all();
        $invoiceById = $invoices->keyBy('id');

        // Current list price: the earliest active price list of the
        // business (there is no "default" flag on price lists).
        $priceList = PriceList::query()
            ->where('business_id', $business->getKey())
            ->where('status', 'active')
            ->orderBy('id')
            ->first();
        $currentPrices = [];
        if ($priceList !== null) {
            $currentPrices = ProductPrice::query()
                ->where('business_id', $business->getKey())
                ->where('price_list_id', $priceList->getKey())
                ->get()
                ->mapWithKeys(fn (ProductPrice $row): array => [(int) $row->product_id.'|'.($row->variant_id ?? 0).'|'.(int) $row->unit_id => (string) $row->price])
                ->all();
        }

        $seen = [];
        $rows = [];
        foreach ($lines as $line) {
            $invoice = $invoiceById->get((int) $line->sales_invoice_id);
            if ($invoice === null) {
                continue;
            }
            $customer = $customers->get((int) $invoice->customer_id);
            if ($customer === null || $customer->is_walk_in) {
                continue;
            }
            $key = (int) $invoice->customer_id.'|'.(int) $line->product_id.'|'.($line->variant_id ?? 0).'|'.(int) $line->unit_id;
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;

            $history = $this->lastPrices->history($business, $customer, (int) $line->product_id, $line->variant_id === null ? null : (int) $line->variant_id, (int) $line->unit_id);
            $last = $history['last']['unit_price'] ?? null;
            $average = $history['average'];
            $current = $currentPrices[(int) $line->product_id.'|'.($line->variant_id ?? 0).'|'.(int) $line->unit_id] ?? null;
            $variance = null;
            if ($last !== null && $current !== null && BigDecimal::of($current)->isPositive()) {
                $variance = (string) BigDecimal::of((string) $last)->minus(BigDecimal::of($current))->dividedBy(BigDecimal::of($current), 4, RoundingMode::HalfUp)->multipliedBy('100')->toScale(2, RoundingMode::HalfUp);
            }

            $rows[] = [
                'name' => $productNames[(int) $line->product_id] ?? (string) $line->product_id,
                'customer' => (string) $customer->name,
                'last_price' => $last === null ? null : $this->str(BigDecimal::of((string) $last)),
                'average_price' => $average === null ? null : $this->str(BigDecimal::of($average)),
                'current_price' => $current === null ? null : $this->str(BigDecimal::of($current)),
                'variance_percent' => $variance,
            ];
        }

        return [
            'columns' => $this->columns(['name', 'customer', 'last_price', 'average_price', 'current_price', 'variance_percent']),
            'rows' => $rows,
            'totals' => [],
            'note' => (string) trans('reports.note_price_variation', ['list' => $priceList === null ? '—' : $priceList->name]),
        ];
    }
    // -- Purchases -----------------------------------------------------

    /** @return ReportResult */
    private function purchasesSummary(Business $business, CarbonImmutable $start, CarbonImmutable $end, ?int $branchId): array
    {
        $invoices = $this->postedPurchases($business, $start, $end, $branchId);
        $gross = $this->sumConverted($invoices, 'total_amount', 'exchange_rate');
        $outstanding = $this->sumOutstanding($invoices);
        $paid = $gross->minus($outstanding)->toScale(4, RoundingMode::HalfUp);

        return [
            'columns' => $this->columns(['metric', 'value']),
            'rows' => [
                ['metric' => (string) trans('reports.metric_purchase_total'), 'value' => $this->str($gross)],
                ['metric' => (string) trans('reports.metric_invoice_count'), 'value' => (string) $invoices->count()],
                ['metric' => (string) trans('reports.metric_paid'), 'value' => $this->str($paid)],
                ['metric' => (string) trans('reports.metric_outstanding'), 'value' => $this->str($outstanding)],
            ],
            'totals' => ['purchase_total' => $this->str($gross)],
            'note' => (string) trans('reports.note_accrual'),
        ];
    }

    /** @return ReportResult */
    private function purchasesBySupplier(Business $business, CarbonImmutable $start, CarbonImmutable $end, ?int $branchId): array
    {
        $invoices = $this->postedPurchases($business, $start, $end, $branchId);
        $suppliers = Supplier::query()->where('business_id', $business->getKey())->get()->keyBy('id');
        $supplierNames = $suppliers->map(fn ($supplier): string => (string) $supplier->name)->all();

        $groups = [];
        foreach ($invoices as $invoice) {
            $id = (string) $invoice->supplier_id;
            $groups[$id] ??= ['label' => $supplierNames[(int) $invoice->supplier_id] ?? (string) $invoice->supplier_id, 'gross' => BigDecimal::zero(), 'outstanding' => BigDecimal::zero(), 'count' => 0];
            $groups[$id]['gross'] = $groups[$id]['gross']->plus(BigDecimal::of((string) $invoice->total_amount)->multipliedBy(BigDecimal::of((string) $invoice->exchange_rate)));
            $groups[$id]['outstanding'] = $groups[$id]['outstanding']->plus(BigDecimal::of($invoice->outstandingAmount())->multipliedBy(BigDecimal::of((string) $invoice->exchange_rate)));
            $groups[$id]['count']++;
        }

        $rows = [];
        $grossTotal = BigDecimal::zero();
        $outTotal = BigDecimal::zero();
        foreach ($groups as $group) {
            $grossTotal = $grossTotal->plus($group['gross']);
            $outTotal = $outTotal->plus($group['outstanding']);
            $rows[] = [
                'name' => $group['label'],
                'invoice_count' => (string) $group['count'],
                'purchase_total' => $this->str($group['gross']->toScale(4, RoundingMode::HalfUp)),
                'paid' => $this->str($group['gross']->minus($group['outstanding'])->toScale(4, RoundingMode::HalfUp)),
                'outstanding' => $this->str($group['outstanding']->toScale(4, RoundingMode::HalfUp)),
            ];
        }

        return [
            'columns' => $this->columns(['name', 'invoice_count', 'purchase_total', 'paid', 'outstanding']),
            'rows' => $rows,
            'totals' => ['purchase_total' => $this->str($grossTotal), 'outstanding' => $this->str($outTotal)],
            'note' => (string) trans('reports.note_accrual'),
        ];
    }

    /** @return ReportResult */
    private function purchasesByProduct(Business $business, CarbonImmutable $start, CarbonImmutable $end, ?int $branchId): array
    {
        $invoices = $this->postedPurchases($business, $start, $end, $branchId);
        $ids = $invoices->map(fn (PurchaseInvoice $inv): int => (int) $inv->getKey())->all();
        $lines = $ids === []
            ? new Collection([])
            : PurchaseInvoiceLine::query()->whereIn('purchase_invoice_id', $ids)->orderBy('id')->get();
        $products = Product::query()->where('business_id', $business->getKey())->get()->keyBy('id');
        $productNames = $products->map(fn ($product): string => (string) $product->name_ar)->all();

        $groups = [];
        foreach ($lines as $line) {
            $id = (string) $line->product_id;
            $groups[$id] ??= ['label' => $productNames[(int) $line->product_id] ?? (string) $line->product_id, 'value' => BigDecimal::zero(), 'qty' => BigDecimal::zero(), 'count' => 0];
            $groups[$id]['value'] = $groups[$id]['value']->plus(BigDecimal::of((string) $line->line_total));
            $groups[$id]['qty'] = $groups[$id]['qty']->plus(BigDecimal::of((string) $line->base_quantity));
            $groups[$id]['count']++;
        }

        $rows = [];
        $total = BigDecimal::zero();
        foreach ($groups as $group) {
            $total = $total->plus($group['value']);
            $rows[] = ['name' => $group['label'], 'quantity' => $this->qty($group['qty']), 'line_count' => (string) $group['count'], 'purchase_total' => $this->str($group['value']->toScale(4, RoundingMode::HalfUp))];
        }

        return [
            'columns' => $this->columns(['name', 'quantity', 'line_count', 'purchase_total']),
            'rows' => $rows,
            'totals' => ['purchase_total' => $this->str($total)],
            'note' => (string) trans('reports.note_accrual'),
        ];
    }

    /** @return ReportResult */
    private function supplierPriceComparison(Business $business, bool $canProfit): array
    {
        // Last POSTED line cost per supplier+product (the F7.6
        // rule) against the product's current moving average cost.
        // No join: the supplier and posted date come from the
        // loaded invoices, so the line stays a plain model.
        $postedInvoices = PurchaseInvoice::query()
            ->where('business_id', $business->getKey())
            ->where('status', PurchaseInvoice::STATUS_POSTED)
            ->orderByDesc('id')
            ->get();
        $invoiceById = $postedInvoices->keyBy('id');
        $ids = $postedInvoices->map(fn (PurchaseInvoice $invoice): int => (int) $invoice->getKey())->all();
        $lines = $ids === []
            ? new Collection([])
            : PurchaseInvoiceLine::query()->whereIn('purchase_invoice_id', $ids)->orderByDesc('id')->get();

        $products = Product::query()->where('business_id', $business->getKey())->get()->keyBy('id');
        $productNames = $products->map(fn ($product): string => (string) $product->name_ar)->all();
        $suppliers = Supplier::query()->where('business_id', $business->getKey())->get()->keyBy('id');
        $supplierNames = $suppliers->map(fn ($supplier): string => (string) $supplier->name)->all();
        $balances = StockBalance::query()->where('business_id', $business->getKey())->get();

        $avgCost = [];
        foreach ($balances as $balance) {
            $key = (int) $balance->product_id;
            $avgCost[$key] = (string) $balance->average_cost;
        }

        $seen = [];
        $rows = [];
        foreach ($lines as $line) {
            $invoice = $invoiceById->get((int) $line->purchase_invoice_id);
            if ($invoice === null) {
                continue;
            }
            $supplierId = (int) $invoice->supplier_id;
            $key = $supplierId.'|'.(int) $line->product_id;
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $average = $avgCost[(int) $line->product_id] ?? null;
            $last = BigDecimal::of((string) $line->cost_snapshot);
            $difference = null;
            if ($average !== null) {
                $difference = $this->str($last->minus(BigDecimal::of($average))->toScale(4, RoundingMode::HalfUp));
            }
            $rows[] = [
                'name' => $productNames[(int) $line->product_id] ?? (string) $line->product_id,
                'supplier' => $supplierNames[$supplierId] ?? (string) $supplierId,
                'last_cost' => $this->str($last),
                'average_cost' => $canProfit && $average !== null ? $this->str(BigDecimal::of($average)) : null,
                'difference' => $canProfit ? $difference : null,
                'posted_at' => $invoice->posted_at === null ? '—' : $invoice->posted_at->toDateString(),
            ];
        }

        return [
            'columns' => $this->columns(['name', 'supplier', 'last_cost', 'average_cost', 'difference', 'posted_at']),
            'rows' => $rows,
            'totals' => [],
            'note' => (string) trans('reports.note_price_comparison'),
        ];
    }

    // -- Inventory -----------------------------------------------------

    /** @return Collection<int, StockBalance> */
    private function stockBalances(Business $business, ?int $branchId): Collection
    {
        $query = StockBalance::query()->where('business_id', $business->getKey());

        if ($branchId !== null) {
            $warehouseIds = Warehouse::query()->where('business_id', $business->getKey())->where('branch_id', $branchId)->pluck('id')->all();
            $query->whereIn('warehouse_id', $warehouseIds);
        }

        return $query->orderBy('id')->get();
    }

    /** @return ReportResult */
    private function inventoryValuation(Business $business, ?int $branchId, bool $canProfit): array
    {
        $balances = $this->stockBalances($business, $branchId);
        $products = Product::query()->where('business_id', $business->getKey())->get()->keyBy('id');
        $productNames = $products->map(fn ($product): string => (string) $product->name_ar)->all();
        $warehouses = Warehouse::query()->where('business_id', $business->getKey())->get()->keyBy('id');
        $warehouseNames = $warehouses->map(fn ($warehouse): string => (string) $warehouse->name)->all();

        $rows = [];
        $total = BigDecimal::zero();
        foreach ($balances as $balance) {
            $value = BigDecimal::of((string) $balance->on_hand)->multipliedBy(BigDecimal::of((string) $balance->average_cost))->toScale(4, RoundingMode::HalfUp);
            $total = $total->plus($value);
            $rows[] = [
                'name' => $productNames[(int) $balance->product_id] ?? (string) $balance->product_id,
                'warehouse' => $warehouseNames[(int) $balance->warehouse_id] ?? (string) $balance->warehouse_id,
                'quantity' => $this->qty(BigDecimal::of((string) $balance->on_hand)),
                'average_cost' => $canProfit ? $this->str(BigDecimal::of((string) $balance->average_cost)) : null,
                'value_amount' => $canProfit ? $this->str($value) : null,
            ];
        }

        return [
            'columns' => $this->columns(['name', 'warehouse', 'quantity', 'average_cost', 'value_amount']),
            'rows' => $rows,
            'totals' => ['value_amount' => $canProfit ? $this->str($total) : null],
            'note' => (string) trans('reports.note_valuation'),
        ];
    }

    /** @return ReportResult */
    private function slowMovers(Business $business): array
    {
        // Velocity is computed straight from the posted sale lines
        // of the last 30 days (the same 30-day window
        // SuggestedPurchaseService uses) over every stocked
        // product — the suggestion list only carries products
        // that already need buying, so a slow product with
        // healthy stock would never appear there.
        $tz = $business->timezone ?: 'Africa/Cairo';
        $cutoff = CarbonImmutable::now($tz)->subDays(30)->startOfDay();
        [$cutStart] = $this->dayCloses->dayBounds($business, $cutoff->toDateString());

        $sold = SalesInvoiceLine::query()
            ->join('sales_invoices', 'sales_invoices.id', '=', 'sales_invoice_lines.sales_invoice_id')
            ->where('sales_invoices.business_id', $business->getKey())
            ->where('sales_invoices.status', SalesInvoice::STATUS_POSTED)
            ->where('sales_invoices.posted_at', '>=', $cutStart)
            ->select('sales_invoice_lines.product_id', DB::raw('SUM(sales_invoice_lines.base_quantity) as qty'))
            ->groupBy('sales_invoice_lines.product_id')
            ->pluck('qty', 'product_id')
            ->all();

        $balances = $this->stockBalances($business, null);
        $products = Product::query()->where('business_id', $business->getKey())->get()->keyBy('id');
        $productNames = $products->map(fn ($product): string => (string) $product->name_ar)->all();
        $suppliers = Supplier::query()->where('business_id', $business->getKey())->get()->keyBy('id');
        $supplierNames = $suppliers->map(fn ($supplier): string => (string) $supplier->name)->all();

        $rows = [];
        foreach ($balances as $balance) {
            $onHand = BigDecimal::of((string) $balance->on_hand);
            if ($onHand->isZero() || $onHand->isNegative()) {
                continue;
            }
            $velocity = BigDecimal::of((string) ($sold[(int) $balance->product_id] ?? '0'))->dividedBy('30', 4, RoundingMode::HalfUp);
            if ($velocity->compareTo(BigDecimal::of('0.1')) >= 0) {
                continue;
            }
            $runOut = $velocity->isZero() ? null : (string) $onHand->dividedBy($velocity, 0, RoundingMode::HalfUp);
            $product = $products->get((int) $balance->product_id);
            $supplierId = $product === null ? null : $product->default_supplier_id;
            $rows[] = [
                'name' => $productNames[(int) $balance->product_id] ?? (string) $balance->product_id,
                'quantity' => $this->qty($onHand),
                'velocity_per_day' => $this->qty($velocity),
                'run_out_days' => $runOut,
                'supplier' => $supplierId === null ? '—' : $supplierNames[(int) $supplierId] ?? (string) $supplierId,
            ];
        }

        return [
            'columns' => $this->columns(['name', 'quantity', 'velocity_per_day', 'run_out_days', 'supplier']),
            'rows' => $rows,
            'totals' => [],
            'note' => (string) trans('reports.note_slow_movers'),
        ];
    }

    /** @return ReportResult */
    private function abcAnalysis(Business $business, CarbonImmutable $start, CarbonImmutable $end, ?int $branchId): array
    {
        $invoices = $this->postedInvoices($business, $start, $end, $branchId);
        $lines = $this->invoiceLines($invoices);
        $products = Product::query()->where('business_id', $business->getKey())->get()->keyBy('id');
        $productNames = $products->map(fn ($product): string => (string) $product->name_ar)->all();

        $values = [];
        foreach ($lines as $line) {
            $id = (string) $line->product_id;
            $values[$id] ??= ['label' => $productNames[(int) $line->product_id] ?? (string) $line->product_id, 'value' => BigDecimal::zero()];
            $values[$id]['value'] = $values[$id]['value']->plus(
                BigDecimal::of((string) $line->line_total)->minus(BigDecimal::of((string) $line->tax_amount))
            );
        }
        uasort($values, fn (array $a, array $b): int => $b['value']->compareTo($a['value']));

        $grand = BigDecimal::zero();
        foreach ($values as $row) {
            $grand = $grand->plus($row['value']);
        }

        $rows = [];
        $cumulative = BigDecimal::zero();
        foreach ($values as $row) {
            $value = $row['value'];
            $cumulative = $cumulative->plus($value);
            $share = $grand->isZero() ? BigDecimal::zero() : $cumulative->dividedBy($grand, 4, RoundingMode::HalfUp)->multipliedBy('100');
            $class = $share->compareTo(BigDecimal::of('80')) <= 0 ? 'A' : ($share->compareTo(BigDecimal::of('95')) <= 0 ? 'B' : 'C');
            $rows[] = [
                'name' => $row['label'],
                'net_sales' => $this->str($value->toScale(4, RoundingMode::HalfUp)),
                'share_percent' => (string) $share->toScale(2, RoundingMode::HalfUp),
                'class' => $class,
            ];
        }

        return [
            'columns' => $this->columns(['name', 'net_sales', 'share_percent', 'class']),
            'rows' => $rows,
            'totals' => ['net_sales' => $this->str($grand)],
            'note' => (string) trans('reports.note_abc'),
        ];
    }

    /** @return ReportResult */
    private function deadStock(Business $business): array
    {
        $tz = $business->timezone ?: 'Africa/Cairo';
        $cutoff = CarbonImmutable::now($tz)->subDays(90)->startOfDay();
        [$cutStart] = $this->dayCloses->dayBounds($business, $cutoff->toDateString());

        $soldProductIds = SalesInvoiceLine::query()
            ->join('sales_invoices', 'sales_invoices.id', '=', 'sales_invoice_lines.sales_invoice_id')
            ->where('sales_invoices.business_id', $business->getKey())
            ->where('sales_invoices.status', SalesInvoice::STATUS_POSTED)
            ->where('sales_invoices.posted_at', '>=', $cutStart)
            ->distinct()
            ->pluck('sales_invoice_lines.product_id')
            ->all();

        $balances = $this->stockBalances($business, null)
            ->filter(fn (StockBalance $balance): bool => BigDecimal::of((string) $balance->on_hand)->isPositive())
            ->filter(fn (StockBalance $balance): bool => ! in_array((int) $balance->product_id, array_map('intval', $soldProductIds), true));
        $products = Product::query()->where('business_id', $business->getKey())->get()->keyBy('id');
        $productNames = $products->map(fn ($product): string => (string) $product->name_ar)->all();
        $warehouses = Warehouse::query()->where('business_id', $business->getKey())->get()->keyBy('id');
        $warehouseNames = $warehouses->map(fn ($warehouse): string => (string) $warehouse->name)->all();

        $rows = [];
        foreach ($balances as $balance) {
            $rows[] = [
                'name' => $productNames[(int) $balance->product_id] ?? (string) $balance->product_id,
                'warehouse' => $warehouseNames[(int) $balance->warehouse_id] ?? (string) $balance->warehouse_id,
                'quantity' => $this->qty(BigDecimal::of((string) $balance->on_hand)),
                'average_cost' => $this->str(BigDecimal::of((string) $balance->average_cost)),
            ];
        }

        return [
            'columns' => $this->columns(['name', 'warehouse', 'quantity', 'average_cost']),
            'rows' => $rows,
            'totals' => [],
            'note' => (string) trans('reports.note_dead_stock'),
        ];
    }

    // -- Aging ---------------------------------------------------------

    /** @return ReportResult */
    private function customerAging(Business $business, ?int $branchId): array
    {
        $tz = $business->timezone ?: 'Africa/Cairo';
        $today = CarbonImmutable::now($tz)->toDateString();

        $query = SalesInvoice::query()
            ->where('business_id', $business->getKey())
            ->where('status', SalesInvoice::STATUS_POSTED);
        if ($branchId !== null) {
            $query->where('branch_id', $branchId);
        }
        $invoices = $query->orderBy('id')->get();
        $customers = Customer::query()->where('business_id', $business->getKey())->get()->keyBy('id');
        $customerNames = $customers->map(fn ($customer): string => (string) $customer->name)->all();

        $rows = [];
        $totals = ['current' => BigDecimal::zero(), 'bucket_1_30' => BigDecimal::zero(), 'bucket_31_60' => BigDecimal::zero(), 'bucket_61_90' => BigDecimal::zero(), 'bucket_90_plus' => BigDecimal::zero()];
        foreach ($invoices as $invoice) {
            $outstanding = BigDecimal::of($invoice->outstandingAmount())->multipliedBy(BigDecimal::of((string) $invoice->exchange_rate));
            if ($outstanding->isZero() || $outstanding->isNegative()) {
                continue;
            }
            $customer = $customers->get((int) $invoice->customer_id);
            $terms = $customer === null ? 0 : (int) $customer->payment_terms_days;
            $due = $invoice->posted_at === null
                ? $today
                : $invoice->posted_at->copy()->setTimezone($tz)->addDays($terms)->toDateString();
            $age = (int) CarbonImmutable::parse($today, $tz)->diffInDays(CarbonImmutable::parse($due, $tz), true);
            $isOverdue = $due < $today;
            $bucket = ! $isOverdue ? 'current' : ($age <= 30 ? 'bucket_1_30' : ($age <= 60 ? 'bucket_31_60' : ($age <= 90 ? 'bucket_61_90' : 'bucket_90_plus')));
            $totals[$bucket] = $totals[$bucket]->plus($outstanding);
            $rows[] = [
                'name' => $customerNames[(int) $invoice->customer_id] ?? (string) $invoice->customer_id,
                'invoice_number' => (string) $invoice->document_number,
                'due_date' => $due,
                'age_days' => (string) ($isOverdue ? $age : 0),
                'bucket' => $bucket,
                'outstanding' => $this->str($outstanding->toScale(4, RoundingMode::HalfUp)),
                'url' => $this->invoiceUrl($business, $invoice),
            ];
        }

        return [
            'columns' => $this->columns(['name', 'invoice_number', 'due_date', 'age_days', 'bucket', 'outstanding']),
            'rows' => $rows,
            'totals' => array_map(fn (BigDecimal $v): string => $this->str($v), $totals),
            'note' => (string) trans('reports.note_aging'),
        ];
    }

    /** @return ReportResult */
    private function supplierAging(Business $business, ?int $branchId): array
    {
        $tz = $business->timezone ?: 'Africa/Cairo';
        $today = CarbonImmutable::now($tz)->toDateString();

        $query = PurchaseInvoice::query()
            ->where('business_id', $business->getKey())
            ->where('status', PurchaseInvoice::STATUS_POSTED);
        if ($branchId !== null) {
            $query->where('branch_id', $branchId);
        }
        $invoices = $query->orderBy('id')->get();
        $suppliers = Supplier::query()->where('business_id', $business->getKey())->get()->keyBy('id');
        $supplierNames = $suppliers->map(fn ($supplier): string => (string) $supplier->name)->all();

        $rows = [];
        $totals = ['current' => BigDecimal::zero(), 'bucket_1_30' => BigDecimal::zero(), 'bucket_31_60' => BigDecimal::zero(), 'bucket_61_90' => BigDecimal::zero(), 'bucket_90_plus' => BigDecimal::zero()];
        foreach ($invoices as $invoice) {
            $outstanding = BigDecimal::of($invoice->outstandingAmount())->multipliedBy(BigDecimal::of((string) $invoice->exchange_rate));
            if ($outstanding->isZero() || $outstanding->isNegative()) {
                continue;
            }
            $supplier = $suppliers->get((int) $invoice->supplier_id);
            $terms = $supplier === null ? 0 : (int) $supplier->payment_terms_days;
            $due = $invoice->posted_at === null
                ? $today
                : $invoice->posted_at->copy()->setTimezone($tz)->addDays($terms)->toDateString();
            $age = (int) CarbonImmutable::parse($today, $tz)->diffInDays(CarbonImmutable::parse($due, $tz), true);
            $isOverdue = $due < $today;
            $bucket = ! $isOverdue ? 'current' : ($age <= 30 ? 'bucket_1_30' : ($age <= 60 ? 'bucket_31_60' : ($age <= 90 ? 'bucket_61_90' : 'bucket_90_plus')));
            $totals[$bucket] = $totals[$bucket]->plus($outstanding);
            $rows[] = [
                'name' => $supplierNames[(int) $invoice->supplier_id] ?? (string) $invoice->supplier_id,
                'invoice_number' => (string) $invoice->document_number,
                'due_date' => $due,
                'age_days' => (string) ($isOverdue ? $age : 0),
                'bucket' => $bucket,
                'outstanding' => $this->str($outstanding->toScale(4, RoundingMode::HalfUp)),
                'url' => $this->purchaseUrl($business, $invoice),
            ];
        }

        return [
            'columns' => $this->columns(['name', 'invoice_number', 'due_date', 'age_days', 'bucket', 'outstanding']),
            'rows' => $rows,
            'totals' => array_map(fn (BigDecimal $v): string => $this->str($v), $totals),
            'note' => (string) trans('reports.note_aging'),
        ];
    }

    /**
     * Installment aging (F15.1, D8): one row per customer +
     * invoice currency, the open rows of ACTIVE plans bucketed
     * by days past the row due date. Bucket amounts are in the
     * invoice currency; the base total converts each row at its
     * invoice's stored exchange rate.
     *
     * @return ReportResult
     */
    private function installmentAging(Business $business): array
    {
        $tz = $business->timezone ?: 'Africa/Cairo';
        $today = CarbonImmutable::now($tz)->toDateString();

        $plans = InstallmentPlan::query()
            ->where('business_id', $business->getKey())
            ->where('status', InstallmentPlan::STATUS_ACTIVE)
            ->with(['customer', 'salesInvoice', 'rows'])
            ->orderBy('id')
            ->get();

        $buckets = ['current', 'bucket_1_30', 'bucket_31_60', 'bucket_61_90', 'bucket_90_plus'];
        $totals = [];
        foreach ($buckets as $bucket) {
            $totals[$bucket] = BigDecimal::zero();
        }
        $totals['total_base'] = BigDecimal::zero();

        /** @var array<string, array<string, BigDecimal|string>> $grouped */
        $grouped = [];

        foreach ($plans as $plan) {
            $invoice = $plan->salesInvoice;
            $currency = $invoice === null ? 'EGP' : (string) $invoice->currency;
            $rate = $invoice === null ? BigDecimal::one() : BigDecimal::of((string) $invoice->exchange_rate);
            $key = (int) $plan->customer_id.'|'.$currency;

            if (! isset($grouped[$key])) {
                $customer = $plan->customer;
                $grouped[$key] = [
                    'name' => $customer === null ? (string) $plan->customer_id : (string) $customer->name,
                    'currency' => $currency,
                    'url' => '/businesses/'.$business->getKey().'/installments/'.$plan->getKey(),
                    'total_base' => BigDecimal::zero(),
                ];
                foreach ($buckets as $bucket) {
                    $grouped[$key][$bucket] = BigDecimal::zero();
                }
            }

            foreach ($plan->rows as $row) {
                if (! in_array($row->status, [
                    InstallmentRow::STATUS_PENDING,
                    InstallmentRow::STATUS_DUE,
                    InstallmentRow::STATUS_OVERDUE,
                    InstallmentRow::STATUS_PARTIAL,
                ], true)) {
                    continue;
                }

                $outstanding = $this->installments->outstandingFor($row);
                if ($outstanding->isZero() || $outstanding->isNegative()) {
                    continue;
                }

                $due = $row->due_date->toDateString();
                $isOverdue = $due < $today;
                $age = $isOverdue
                    ? (int) CarbonImmutable::parse($today, $tz)->diffInDays(CarbonImmutable::parse($due, $tz), true)
                    : 0;
                $bucket = ! $isOverdue ? 'current' : ($age <= 30 ? 'bucket_1_30' : ($age <= 60 ? 'bucket_31_60' : ($age <= 90 ? 'bucket_61_90' : 'bucket_90_plus')));

                /** @var BigDecimal $groupBucket */
                $groupBucket = $grouped[$key][$bucket];
                $grouped[$key][$bucket] = $groupBucket->plus($outstanding);
                $totals[$bucket] = $totals[$bucket]->plus($outstanding->multipliedBy($rate));
                $totals['total_base'] = $totals['total_base']->plus($outstanding->multipliedBy($rate));

                /** @var BigDecimal $groupBase */
                $groupBase = $grouped[$key]['total_base'];
                $grouped[$key]['total_base'] = $groupBase->plus($outstanding->multipliedBy($rate));
            }
        }

        $rows = [];
        foreach ($grouped as $group) {
            $total = BigDecimal::zero();
            foreach ($buckets as $bucket) {
                /** @var BigDecimal $bucketValue */
                $bucketValue = $group[$bucket];
                $total = $total->plus($bucketValue);
            }

            if ($total->isZero()) {
                continue;
            }

            $row = [
                'name' => $group['name'],
                'currency' => $group['currency'],
                'total' => $this->str($total),
                'total_base' => $this->str($group['total_base']),
                'url' => $group['url'],
            ];
            foreach ($buckets as $bucket) {
                /** @var BigDecimal $bucketValue */
                $bucketValue = $group[$bucket];
                $row[$bucket] = $this->str($bucketValue);
            }
            $rows[] = $row;
        }

        return [
            'columns' => $this->columns(['name', 'currency', 'current', 'bucket_1_30', 'bucket_31_60', 'bucket_61_90', 'bucket_90_plus', 'total', 'total_base']),
            'rows' => $rows,
            'totals' => array_map(fn (BigDecimal $v): string => $this->str($v), $totals),
            'note' => (string) trans('reports.note_installment_aging'),
        ];
    }

    /**
     * Consignment stock (F15.3 D6): one row per on-hand lot
     * (received receipt, remaining > 0) with the supplier,
     * the warehouse, the product, the remaining quantity,
     * the agreed unit cost and the lot's value. The lots
     * are the memo record — the stock is not ours, so it
     * never appears in the inventory valuation.
     *
     * @return ReportResult
     */
    private function consignmentStock(Business $business): array
    {
        $lots = ConsignmentReceiptLine::query()
            ->join('consignment_receipts', 'consignment_receipts.id', '=', 'consignment_receipt_lines.consignment_receipt_id')
            ->where('consignment_receipts.business_id', $business->getKey())
            ->where('consignment_receipts.status', ConsignmentReceipt::STATUS_RECEIVED)
            ->where('consignment_receipt_lines.quantity_remaining', '>', '0')
            ->select('consignment_receipt_lines.*')
            ->with(['receipt:id,document_number,supplier_id,warehouse_id', 'receipt.supplier:id,name', 'receipt.warehouse:id,name', 'product:id,name_ar'])
            ->orderBy('consignment_receipts.id')
            ->orderBy('consignment_receipt_lines.sort_order')
            ->get();

        $rows = [];
        $totalValue = BigDecimal::zero();

        foreach ($lots as $lot) {
            $value = BigDecimal::of($lot->quantity_remaining)->multipliedBy(BigDecimal::of($lot->agreed_unit_cost))->toScale(4, RoundingMode::HalfUp);
            $totalValue = $totalValue->plus($value);

            $rows[] = [
                'receipt_number' => $lot->receipt->document_number,
                'supplier' => $lot->receipt->supplier->name,
                'warehouse' => $lot->receipt->warehouse->name,
                'product' => $lot->product->name_ar,
                'on_hand' => $this->str(BigDecimal::of($lot->quantity_remaining)),
                'agreed_unit_cost' => $this->str(BigDecimal::of($lot->agreed_unit_cost)),
                'value_amount' => $this->str($value),
            ];
        }

        return [
            'columns' => $this->columns(['receipt_number', 'supplier', 'warehouse', 'product', 'on_hand', 'agreed_unit_cost', 'value_amount']),
            'rows' => $rows,
            'totals' => ['value_amount' => $this->str($totalValue)],
            'note' => (string) trans('reports.note_consignment_stock'),
        ];
    }

    /**
     * Amounts due to consignors (F15.3 D6): one row per
     * consignment purchase invoice — the total, what
     * customer returns took back, what was paid, and the
     * outstanding. The outstanding comes from the
     * allocatable registry, so it is the same number the
     * supplier statement and the payment flow see.
     *
     * @return ReportResult
     */
    private function consignmentDue(Business $business): array
    {
        $invoices = PurchaseInvoice::query()
            ->where('business_id', $business->getKey())
            ->where('is_consignment', true)
            ->where('status', PurchaseInvoice::STATUS_POSTED)
            ->with(['supplier:id,name'])
            ->orderBy('posted_at')
            ->orderBy('id')
            ->get();

        $rows = [];
        $totals = [
            'total' => BigDecimal::zero(),
            'returned' => BigDecimal::zero(),
            'paid' => BigDecimal::zero(),
            'outstanding' => BigDecimal::zero(),
        ];

        foreach ($invoices as $invoice) {
            $resolved = AllocatableDocumentRegistry::resolve($business, 'purchase_invoice', $invoice->getKey());

            if ($resolved === null) {
                continue;
            }

            $total = BigDecimal::of($invoice->total_amount);
            $netTotal = BigDecimal::of($resolved['total']);
            $outstanding = BigDecimal::of($resolved['outstanding']);
            $returned = $total->minus($netTotal);
            $paid = $netTotal->minus($outstanding);

            $totals['total'] = $totals['total']->plus($total);
            $totals['returned'] = $totals['returned']->plus($returned);
            $totals['paid'] = $totals['paid']->plus($paid);
            $totals['outstanding'] = $totals['outstanding']->plus($outstanding);

            $rows[] = [
                'document_number' => $invoice->document_number,
                'supplier' => $invoice->supplier->name,
                'currency' => (string) $invoice->currency,
                'total' => $this->str($total),
                'returned' => $this->str($returned),
                'paid' => $this->str($paid),
                'outstanding' => $this->str($outstanding),
                'url' => '/businesses/'.$business->getKey().'/purchasing/invoices/'.$invoice->getKey(),
            ];
        }

        return [
            'columns' => $this->columns(['document_number', 'supplier', 'currency', 'total', 'returned', 'paid', 'outstanding']),
            'rows' => $rows,
            'totals' => array_map(fn (BigDecimal $v): string => $this->str($v), $totals),
            'note' => (string) trans('reports.note_consignment_due'),
        ];
    }

    // -- Payments & accounts -------------------------------------------

    /** @return ReportResult */
    private function destinationBreakdown(Business $business, CarbonImmutable $start, CarbonImmutable $end, ?int $branchId, User $viewer): array
    {
        $visibleIds = $this->visibleAccountIds($business, $viewer);
        $movements = $this->periodMovements($business, $start, $end, $branchId, $visibleIds);
        /** @var Collection<int, CashAccount> $accounts */
        $accounts = CashAccount::query()->whereIn('id', $visibleIds)->get()->keyBy('id');

        $groups = [];
        foreach ($movements as $movement) {
            $account = $accounts->get((int) $movement->cash_account_id);
            $id = (string) $movement->cash_account_id;
            $groups[$id] ??= ['label' => $account === null ? '—' : (string) ($account->name_ar ?? $account->name_en), 'in' => BigDecimal::zero(), 'out' => BigDecimal::zero()];
            $amount = BigDecimal::of((string) $movement->signed_amount);
            if ($amount->isPositive()) {
                $groups[$id]['in'] = $groups[$id]['in']->plus($amount);
            } else {
                $groups[$id]['out'] = $groups[$id]['out']->plus($amount->abs());
            }
        }

        $rows = [];
        $inTotal = BigDecimal::zero();
        $outTotal = BigDecimal::zero();
        foreach ($groups as $group) {
            $inTotal = $inTotal->plus($group['in']);
            $outTotal = $outTotal->plus($group['out']);
            $rows[] = [
                'name' => $group['label'],
                'inflows' => $this->str($group['in']->toScale(4, RoundingMode::HalfUp)),
                'outflows' => $this->str($group['out']->toScale(4, RoundingMode::HalfUp)),
                'net' => $this->str($group['in']->minus($group['out'])->toScale(4, RoundingMode::HalfUp)),
            ];
        }

        return [
            'columns' => $this->columns(['name', 'inflows', 'outflows', 'net']),
            'rows' => $rows,
            'totals' => ['inflows' => $this->str($inTotal), 'outflows' => $this->str($outTotal)],
            'note' => (string) trans('reports.note_cash'),
        ];
    }

    /** @return ReportResult */
    private function receiptsByCashier(Business $business, CarbonImmutable $start, CarbonImmutable $end, ?int $branchId, User $viewer): array
    {
        $visibleIds = $this->visibleAccountIds($business, $viewer);
        $movements = $this->periodMovements($business, $start, $end, $branchId, $visibleIds)
            ->whereIn('movement_type', ['customer_collection', 'customer_advance']);
        $names = $this->userNames($movements->map(fn (CashAccountMovement $m): ?int => $m->created_by)->filter()->unique()->values()->all());

        $groups = [];
        foreach ($movements as $movement) {
            $id = (string) ($movement->created_by ?? 0);
            $groups[$id] ??= ['label' => $names[(int) $movement->created_by] ?? '—', 'total' => BigDecimal::zero(), 'count' => 0];
            $groups[$id]['total'] = $groups[$id]['total']->plus(BigDecimal::of((string) $movement->signed_amount));
            $groups[$id]['count']++;
        }

        $rows = [];
        $total = BigDecimal::zero();
        foreach ($groups as $group) {
            $total = $total->plus($group['total']);
            $rows[] = ['name' => $group['label'], 'receipt_count' => (string) $group['count'], 'collections' => $this->str($group['total']->toScale(4, RoundingMode::HalfUp))];
        }

        // Phase 20 (F20.6): named column — the cash movement's
        // creator, exactly as the movement screen shows it.
        return [
            'columns' => array_merge(
                [['key' => 'name', 'label' => (string) trans('reports.col_created_by')]],
                $this->columns(['receipt_count', 'collections']),
            ),
            'rows' => $rows,
            'totals' => ['collections' => $this->str($total)],
            'note' => trans('attribution.column_note', ['column' => trans('attribution.columns.movement_created_by')]).' '.trans('reports.note_cash'),
        ];
    }

    /** @return Collection<int, Payment> */
    private function postedReceipts(Business $business, ?int $branchId): Collection
    {
        $query = Payment::query()
            ->where('business_id', $business->getKey())
            ->where('payment_type', Payment::TYPE_RECEIPT)
            ->where('status', Payment::STATUS_POSTED)
            ->orderBy('id');

        if ($branchId !== null) {
            $query->where('branch_id', $branchId);
        }

        return $query->get();
    }

    private function partyName(Payment $payment): string
    {
        if ($payment->party_type === 'customer' && $payment->party_id !== null) {
            $customer = Customer::query()->find($payment->party_id);

            return $customer === null ? (string) $payment->party_id : (string) $customer->name;
        }
        if ($payment->party_type === 'supplier' && $payment->party_id !== null) {
            $supplier = Supplier::query()->find($payment->party_id);

            return $supplier === null ? (string) $payment->party_id : (string) $supplier->name;
        }

        return '—';
    }

    /** @return ReportResult */
    private function unallocatedReceipts(Business $business, ?int $branchId): array
    {
        $rows = [];
        $total = BigDecimal::zero();
        foreach ($this->postedReceipts($business, $branchId) as $payment) {
            $unapplied = BigDecimal::of($payment->unappliedAmount());
            if ($unapplied->isZero()) {
                continue;
            }
            $allocated = BigDecimal::of((string) $payment->total_amount)->minus($unapplied);
            if (! $allocated->isZero()) {
                continue;
            }
            $total = $total->plus($unapplied);
            $rows[] = [
                'name' => (string) $payment->document_number,
                'party' => $this->partyName($payment),
                'total_amount' => $this->str(BigDecimal::of((string) $payment->total_amount)),
                'unapplied_amount' => $this->str($unapplied->toScale(4, RoundingMode::HalfUp)),
                'created_at' => $payment->created_at === null ? '—' : $payment->created_at->toDateString(),
            ];
        }

        return [
            'columns' => $this->columns(['name', 'party', 'total_amount', 'unapplied_amount', 'created_at']),
            'rows' => $rows,
            'totals' => ['unapplied_amount' => $this->str($total)],
            'note' => (string) trans('reports.note_cash'),
        ];
    }

    /** @return ReportResult */
    private function overpayments(Business $business, ?int $branchId): array
    {
        $rows = [];
        $total = BigDecimal::zero();
        foreach ($this->postedReceipts($business, $branchId) as $payment) {
            $unapplied = BigDecimal::of($payment->unappliedAmount());
            if ($unapplied->isZero()) {
                continue;
            }
            $allocated = BigDecimal::of((string) $payment->total_amount)->minus($unapplied);
            if ($allocated->isZero()) {
                continue;
            }
            $total = $total->plus($unapplied);
            $rows[] = [
                'name' => (string) $payment->document_number,
                'party' => $this->partyName($payment),
                'total_amount' => $this->str(BigDecimal::of((string) $payment->total_amount)),
                'allocated_amount' => $this->str($allocated->toScale(4, RoundingMode::HalfUp)),
                'unapplied_amount' => $this->str($unapplied->toScale(4, RoundingMode::HalfUp)),
                'created_at' => $payment->created_at === null ? '—' : $payment->created_at->toDateString(),
            ];
        }

        return [
            'columns' => $this->columns(['name', 'party', 'total_amount', 'allocated_amount', 'unapplied_amount', 'created_at']),
            'rows' => $rows,
            'totals' => ['unapplied_amount' => $this->str($total)],
            'note' => (string) trans('reports.note_cash'),
        ];
    }

    /** @return ReportResult */
    private function reversedPayments(Business $business, ?int $branchId): array
    {
        $query = Payment::query()
            ->where('business_id', $business->getKey())
            ->where('status', Payment::STATUS_REVERSED)
            ->orderBy('id');
        if ($branchId !== null) {
            $query->where('branch_id', $branchId);
        }

        $rows = [];
        $total = BigDecimal::zero();
        foreach ($query->get() as $payment) {
            $total = $total->plus(BigDecimal::of((string) $payment->total_amount));
            $rows[] = [
                'name' => (string) $payment->document_number,
                'party' => $this->partyName($payment),
                'payment_type' => (string) $payment->payment_type,
                'total_amount' => $this->str(BigDecimal::of((string) $payment->total_amount)),
                'reverses' => $payment->reverses_payment_id === null ? '—' : (string) $payment->reverses_payment_id,
                'created_at' => $payment->created_at === null ? '—' : $payment->created_at->toDateString(),
            ];
        }

        return [
            'columns' => $this->columns(['name', 'party', 'payment_type', 'total_amount', 'reverses', 'created_at']),
            'rows' => $rows,
            'totals' => ['total_amount' => $this->str($total)],
            'note' => (string) trans('reports.note_cash'),
        ];
    }

    /** @return ReportResult */
    private function duplicateReferenceWarnings(Business $business, ?int $branchId): array
    {
        $query = Payment::query()
            ->where('business_id', $business->getKey())
            ->where('has_duplicate_reference', true)
            ->orderBy('id');
        if ($branchId !== null) {
            $query->where('branch_id', $branchId);
        }
        $payments = $query->get();
        $references = PaymentSplit::query()
            ->whereIn('payment_id', $payments->map(fn (Payment $p): int => (int) $p->getKey())->all())
            ->get()
            ->groupBy('payment_id');

        $rows = [];
        foreach ($payments as $payment) {
            $refs = $references->get((int) $payment->getKey(), collect())
                ->map(fn ($split): string => (string) ($split->external_reference ?? ''))
                ->filter()
                ->unique()
                ->values()
                ->implode(', ');
            $rows[] = [
                'name' => (string) $payment->document_number,
                'party' => $this->partyName($payment),
                'reference' => $refs === '' ? '—' : $refs,
                'total_amount' => $this->str(BigDecimal::of((string) $payment->total_amount)),
                'created_at' => $payment->created_at === null ? '—' : $payment->created_at->toDateString(),
            ];
        }

        return [
            'columns' => $this->columns(['name', 'party', 'reference', 'total_amount', 'created_at']),
            'rows' => $rows,
            'totals' => [],
            'note' => (string) trans('reports.note_duplicate_reference'),
        ];
    }

    /** @return ReportResult */
    private function variances(Business $business, string $from, string $to, ?int $branchId): array
    {
        $tz = $business->timezone ?: 'Africa/Cairo';
        [$start, $end] = $this->rangeBounds($business, $from, $to);

        $rows = [];

        $sessions = CashSession::query()
            ->where('business_id', $business->getKey())
            ->where('status', CashSession::STATUS_LOCKED)
            ->where('closed_at', '>=', $start)
            ->where('closed_at', '<', $end);
        if ($branchId !== null) {
            $sessions->where('branch_id', $branchId);
        }
        $accounts = CashAccount::query()->where('business_id', $business->getKey())->get()->keyBy('id');
        foreach ($sessions->orderBy('id')->get() as $session) {
            $variance = BigDecimal::of((string) ($session->variance ?? '0'));
            if ($variance->isZero()) {
                continue;
            }
            $account = $accounts->get((int) $session->cash_account_id);
            $rows[] = [
                'name' => (string) $session->session_number,
                'kind' => 'cash_session',
                'account' => $account === null ? '—' : (string) ($account->name_ar ?? $account->name_en),
                'variance' => $this->str($variance->toScale(4, RoundingMode::HalfUp)),
                'closed_at' => $session->closed_at === null ? '—' : $session->closed_at->copy()->setTimezone($tz)->toDateString(),
                'url' => '/businesses/'.$business->getKey().'/cash-accounts/'.$session->cash_account_id.'/sessions/'.$session->getKey(),
            ];
        }

        // whereDate, not a plain string comparison: the date
        // column serializes as 'Y-m-d H:i:s', so '<= 2026-12-03'
        // would silently exclude the 3rd (the F9.3 date lesson).
        $closes = DayClose::query()
            ->where('business_id', $business->getKey())
            ->where('status', DayClose::STATUS_LOCKED)
            ->whereDate('date', '>=', $from)
            ->whereDate('date', '<=', $to)
            ->orderBy('id')
            ->get();
        foreach ($closes as $close) {
            $drift = $this->dayCloses->recomputeDrift($close);
            /** @var Collection<int, DayCloseLine> $lines */
            $lines = $close->lines()->get();
            foreach ($lines as $line) {
                $stored = BigDecimal::of((string) ($line->variance ?? '0'));
                $driftValue = BigDecimal::of((string) ($drift[(int) $line->cash_account_id]['drift'] ?? '0'));
                $variance = $stored->isZero() ? $driftValue : $stored;
                if ($variance->isZero()) {
                    continue;
                }
                $account = $accounts->get((int) $line->cash_account_id);
                $rows[] = [
                    'name' => (string) $close->date->toDateString(),
                    'kind' => 'day_close',
                    'account' => $account === null ? '—' : (string) ($account->name_ar ?? $account->name_en),
                    'variance' => $this->str($variance->toScale(4, RoundingMode::HalfUp)),
                    'closed_at' => (string) $close->date->toDateString(),
                    'url' => '/businesses/'.$business->getKey().'/day-closes/'.$close->getKey(),
                ];
            }
        }

        return [
            'columns' => $this->columns(['name', 'kind', 'account', 'variance', 'closed_at']),
            'rows' => $rows,
            'totals' => [],
            'note' => (string) trans('reports.note_variances'),
        ];
    }

    /** @return ReportResult */
    private function transfersInTransit(Business $business, ?int $branchId): array
    {
        $query = InternalTransfer::query()
            ->where('business_id', $business->getKey())
            ->where('status', InternalTransfer::STATUS_IN_TRANSIT)
            ->orderBy('id');
        if ($branchId !== null) {
            // Transfers carry no branch of their own — filter by
            // the branch of either account.
            $branchAccountIds = CashAccount::query()
                ->where('business_id', $business->getKey())
                ->where('branch_id', $branchId)
                ->pluck('id')
                ->all();
            $query->where(function ($q) use ($branchAccountIds): void {
                $q->whereIn('from_account_id', $branchAccountIds)->orWhereIn('to_account_id', $branchAccountIds);
            });
        }
        $accounts = CashAccount::query()->where('business_id', $business->getKey())->get()->keyBy('id');

        $rows = [];
        $total = BigDecimal::zero();
        foreach ($query->get() as $transfer) {
            $total = $total->plus(BigDecimal::of((string) $transfer->amount));
            $from = $accounts->get((int) $transfer->from_account_id);
            $to = $accounts->get((int) $transfer->to_account_id);
            $rows[] = [
                'name' => (string) $transfer->transfer_number,
                'from_account' => $from === null ? '—' : (string) ($from->name_ar ?? $from->name_en),
                'to_account' => $to === null ? '—' : (string) ($to->name_ar ?? $to->name_en),
                'amount' => $this->str(BigDecimal::of((string) $transfer->amount)),
                'currency' => (string) $transfer->currency,
                'created_at' => $transfer->created_at === null ? '—' : $transfer->created_at->toDateString(),
            ];
        }

        return [
            'columns' => $this->columns(['name', 'from_account', 'to_account', 'amount', 'currency', 'created_at']),
            'rows' => $rows,
            'totals' => ['amount' => $this->str($total)],
            'note' => (string) trans('reports.note_cash'),
        ];
    }

    /** @return ReportResult */
    private function dormantAccounts(Business $business): array
    {
        $tz = $business->timezone ?: 'Africa/Cairo';
        $cutoff = CarbonImmutable::now($tz)->subDays(90);
        [$cutStart] = $this->dayCloses->dayBounds($business, $cutoff->toDateString());

        $recentIds = CashAccountMovement::query()
            ->where('business_id', $business->getKey())
            ->where('transaction_at', '>=', $cutStart)
            ->distinct()
            ->pluck('cash_account_id')
            ->all();

        /** @var Collection<int, CashAccount> $accounts */
        $accounts = CashAccount::query()
            ->where('business_id', $business->getKey())
            ->where('status', CashAccount::STATUS_ACTIVE)
            ->whereNotIn('id', $recentIds)
            ->orderBy('id')
            ->get();

        $lastDates = CashAccountMovement::query()
            ->where('business_id', $business->getKey())
            ->whereIn('cash_account_id', $accounts->map(fn (CashAccount $a): int => (int) $a->getKey())->all())
            ->select('cash_account_id', DB::raw('MAX(transaction_at) as last_at'))
            ->groupBy('cash_account_id')
            ->pluck('last_at', 'cash_account_id')
            ->all();

        $rows = [];
        foreach ($accounts as $account) {
            $last = $lastDates[(int) $account->getKey()] ?? null;
            $rows[] = [
                'name' => (string) ($account->name_ar ?? $account->name_en),
                'type' => (string) $account->type,
                'currency' => (string) $account->currency,
                'last_movement' => $last === null ? (string) trans('reports.never') : CarbonImmutable::parse((string) $last)->setTimezone($tz)->toDateString(),
            ];
        }

        return [
            'columns' => $this->columns(['name', 'type', 'currency', 'last_movement']),
            'rows' => $rows,
            'totals' => [],
            'note' => (string) trans('reports.note_dormant'),
        ];
    }

    /** @return ReportResult */
    private function negativeAccounts(Business $business, User $viewer): array
    {
        /** @var Collection<int, CashAccount> $accounts */
        $accounts = CashAccount::query()->where('business_id', $business->getKey())->orderBy('id')->get();

        $rows = [];
        foreach ($accounts as $account) {
            $balance = BigDecimal::of(CashAccountMovement::balanceFor($account));
            if (! $balance->isNegative()) {
                continue;
            }
            $rows[] = [
                'name' => (string) ($account->name_ar ?? $account->name_en),
                'type' => (string) $account->type,
                'currency' => (string) $account->currency,
                'balance' => $this->canViewBalance($business, $viewer, $account) ? $this->str($balance->toScale(4, RoundingMode::HalfUp)) : null,
            ];
        }

        return [
            'columns' => $this->columns(['name', 'type', 'currency', 'balance']),
            'rows' => $rows,
            'totals' => [],
            'note' => (string) trans('reports.note_negative'),
        ];
    }

    // -- Financial -------------------------------------------------------

    /**
     * Sub-ledgers vs GL control accounts, point in time
     * (F10.3, Phase 10 gate). One row per control account;
     * variance = sub-ledger − GL and must be zero on a clean
     * book. The sub-ledgers are invoice/document based; party
     * opening balances posted through the opening-balances
     * flow are included on both sides (plan D5).
     *
     * @return ReportResult
     */
    private function glReconciliation(Business $business): array
    {
        $specs = [
            ['label' => (string) trans('reports.row_receivables'), 'role' => 'receivables', 'sub' => $this->receivablesSubledger($business)],
            ['label' => (string) trans('reports.row_payables'), 'role' => 'payables', 'sub' => $this->payablesSubledger($business)],
            ['label' => (string) trans('reports.row_inventory'), 'role' => 'inventory', 'sub' => $this->inventorySubledger($business)],
            ['label' => (string) trans('reports.row_customer_advances'), 'role' => 'customer_advances', 'sub' => $this->advancesSubledger($business)],
            ['label' => (string) trans('reports.row_cheques_under_collection'), 'role' => 'cheques_under_collection', 'sub' => $this->chequesSubledger($business)],
        ];

        foreach ($this->cashCodeTotals($business) as $code => $spec) {
            $specs[] = ['label' => $spec['label'], 'roles' => $spec['roles'], 'sub' => $spec['total']];
        }

        $rows = [];
        $totalVariance = BigDecimal::zero();
        foreach ($specs as $spec) {
            $roles = $spec['roles'] ?? [$spec['role']];
            $gl = $this->glBalanceForRoles($business, $roles);
            $variance = $spec['sub']->minus($gl)->toScale(4, RoundingMode::HalfUp);
            $totalVariance = $totalVariance->plus($variance);
            $rows[] = [
                'account' => $spec['label'],
                'sub_ledger' => $this->str($spec['sub']),
                'gl' => $this->str($gl),
                'variance' => $this->str($variance),
            ];
        }

        return [
            'columns' => $this->columns(['account', 'sub_ledger', 'gl', 'variance']),
            'rows' => $rows,
            'totals' => ['variance' => $this->str($totalVariance->toScale(4, RoundingMode::HalfUp))],
            'note' => (string) trans('reports.note_gl_reconciliation'),
        ];
    }

    /**
     * Unmatched statement items (F11.4): statement lines with no
     * ledger movement, plus posted movements on bank/wallet accounts
     * with no statement match, in the period. Cashbox is excluded —
     * its reconciliation is the count workflow (F5.9), not a bank
     * statement. Statement lines overlap the period by the
     * STATEMENT's period; movements fall in the Cairo-day range.
     *
     * @return array{columns: list<array{key: string, label: string}>, rows: list<array<string, mixed>>, totals: array<string, string>, note: string|null}
     */
    private function unmatchedStatementItems(Business $business, string $from, string $to, CarbonImmutable $start, CarbonImmutable $end, ?int $branchId): array
    {
        $rows = [];
        $lineTotal = BigDecimal::zero();
        $movementTotal = BigDecimal::zero();

        /** @var Collection<int, BankStatementItem> $lines */
        $lines = BankStatementItem::query()
            ->whereHas('statement', fn ($query) => $query
                ->where('business_id', $business->getKey())
                ->where('period_from', '<=', $to)
                ->where('period_to', '>=', $from))
            ->whereDoesntHave('match')
            ->with('statement.cashAccount')
            ->orderBy('occurred_on')
            ->orderBy('id')
            ->get();

        foreach ($lines as $line) {
            $account = $line->statement->cashAccount;
            if ($branchId !== null && (int) $account->branch_id !== $branchId) {
                continue;
            }
            $amount = BigDecimal::of($line->amount);
            $lineTotal = $lineTotal->plus($amount);
            $rows[] = [
                'kind' => (string) trans('reports.unmatched_kind_statement_line'),
                'account' => (string) $account->name_ar,
                'date' => $line->occurred_on->toDateString(),
                'reference' => $line->reference ?? '—',
                'amount' => $this->str($amount),
                'url' => route('businesses.cash-accounts.statements.show', [$business, $account, $line->statement]),
            ];
        }

        $statementAccountTypes = [
            CashAccount::TYPE_BANK,
            CashAccount::TYPE_INSTAPAY,
            CashAccount::TYPE_VODAFONE_CASH,
            CashAccount::TYPE_WALLET,
            CashAccount::TYPE_CARD_CLEARING,
        ];

        /** @var Collection<int, CashAccountMovement> $movements */
        $movements = CashAccountMovement::query()
            ->where('business_id', $business->getKey())
            ->where('posting_status', CashAccountMovement::STATUS_POSTED)
            ->where('transaction_at', '>=', $start)
            ->where('transaction_at', '<', $end)
            ->whereDoesntHave('bankStatementMatch')
            ->whereHas('account', fn ($query) => $query->whereIn('type', $statementAccountTypes))
            ->when($branchId !== null, fn ($query) => $query->where('branch_id', $branchId))
            ->with('account')
            ->orderBy('transaction_at')
            ->orderBy('id')
            ->get();

        foreach ($movements as $movement) {
            $amount = BigDecimal::of($movement->signed_amount);
            $movementTotal = $movementTotal->plus($amount);
            $rows[] = [
                'kind' => (string) trans('reports.unmatched_kind_movement'),
                'account' => (string) $movement->account->name_ar,
                'date' => $movement->transaction_at->toDateString(),
                'reference' => $movement->external_reference ?? $movement->movement_number,
                'amount' => $this->str($amount),
                'url' => route('businesses.cash-accounts.movements', [$business, $movement->account]),
            ];
        }

        return [
            'columns' => $this->columns(['kind', 'account', 'date', 'reference', 'amount']),
            'rows' => $rows,
            'totals' => [
                'statement_lines' => $this->str($lineTotal),
                'movements' => $this->str($movementTotal),
            ],
            'note' => (string) trans('reports.note_unmatched_statement_items'),
        ];
    }

    private function receivablesSubledger(Business $business): BigDecimal
    {
        /** @var Collection<int, SalesInvoice> $invoices */
        $invoices = SalesInvoice::query()
            ->where('business_id', $business->getKey())
            ->where('status', SalesInvoice::STATUS_POSTED)
            ->get();

        $openings = $this->sumAmounts(
            Customer::query()->where('business_id', $business->getKey())->get(),
            'opening_balance',
        );

        return $this->sumOutstanding($invoices)->plus($openings)->toScale(4, RoundingMode::HalfUp);
    }

    private function payablesSubledger(Business $business): BigDecimal
    {
        /** @var Collection<int, PurchaseInvoice> $invoices */
        $invoices = PurchaseInvoice::query()
            ->where('business_id', $business->getKey())
            ->where('status', PurchaseInvoice::STATUS_POSTED)
            ->get();

        $total = BigDecimal::zero();
        foreach ($invoices as $invoice) {
            $outstanding = BigDecimal::of((string) $invoice->total_amount)
                ->minus(BigDecimal::of($invoice->allocatedAmount()))
                ->minus(BigDecimal::of($invoice->returnedAmount()))
                ->minus(BigDecimal::of($invoice->creditedAmount()))
                ->multipliedBy(BigDecimal::of((string) $invoice->exchange_rate));
            $total = $total->plus($outstanding);
        }

        $openings = $this->sumAmounts(
            Supplier::query()->where('business_id', $business->getKey())->get(),
            'opening_balance',
        );

        return $total->plus($openings)->toScale(4, RoundingMode::HalfUp);
    }

    private function inventorySubledger(Business $business): BigDecimal
    {
        $total = BigDecimal::zero();
        foreach ($this->stockBalances($business, null) as $balance) {
            $total = $total->plus(
                BigDecimal::of((string) $balance->on_hand)
                    ->multipliedBy(BigDecimal::of((string) $balance->average_cost)),
            );
        }

        return $total->toScale(4, RoundingMode::HalfUp);
    }

    private function advancesSubledger(Business $business): BigDecimal
    {
        /** @var Collection<int, Payment> $receipts */
        $receipts = Payment::query()
            ->where('business_id', $business->getKey())
            ->where('party_type', 'customer')
            ->where('payment_type', Payment::TYPE_RECEIPT)
            ->where('status', Payment::STATUS_POSTED)
            ->get();

        $total = BigDecimal::zero();
        foreach ($receipts as $receipt) {
            $total = $total->plus(
                BigDecimal::of($receipt->unappliedAmount())
                    ->multipliedBy(BigDecimal::of((string) $receipt->exchange_rate)),
            );
        }

        return $total->toScale(4, RoundingMode::HalfUp);
    }

    private function chequesSubledger(Business $business): BigDecimal
    {
        /** @var Collection<int, Cheque> $cheques */
        $cheques = Cheque::query()
            ->where('business_id', $business->getKey())
            ->where('direction', Cheque::DIRECTION_RECEIVED)
            ->whereIn('status', [Cheque::STATUS_IN_HAND, Cheque::STATUS_DEPOSITED])
            ->get();

        return $this->sumAmounts($cheques, 'amount');
    }

    /**
     * Cash sub-ledger per GL code: Σ (opening + movements)
     * over the accounts whose type maps to the code. Several
     * types share one GL account (bank + card clearing →
     * 1120; instapay + vodafone_cash + wallet → 1130), so the
     * rows are per code, not per type — otherwise the GL side
     * would be counted once per type.
     *
     * @return array<int|string, array{label: string, roles: list<string>, total: BigDecimal}>
     */
    private function cashCodeTotals(Business $business): array
    {
        $typeToCode = [
            CashAccount::TYPE_CASHBOX => '1110',
            CashAccount::TYPE_BANK => '1120',
            CashAccount::TYPE_INSTAPAY => '1130',
            CashAccount::TYPE_VODAFONE_CASH => '1130',
            CashAccount::TYPE_WALLET => '1130',
            CashAccount::TYPE_CARD_CLEARING => '1120',
            CashAccount::TYPE_CUSTODY => '1421',
        ];
        $codeToRoles = [
            '1110' => ['cashbox'],
            '1120' => ['bank_account', 'card_clearing'],
            '1130' => ['instapay', 'vodafone_cash', 'wallet'],
            '1421' => ['custody_account'],
        ];

        /** @var Collection<int, CashAccount> $accounts */
        $accounts = CashAccount::query()->where('business_id', $business->getKey())->orderBy('id')->get();

        $totals = [];
        foreach ($accounts as $account) {
            $code = $typeToCode[$account->type] ?? null;
            if ($code === null) {
                continue;
            }
            $totals[$code] ??= ['label' => (string) trans('reports.row_cash_'.$code), 'roles' => $codeToRoles[$code], 'total' => BigDecimal::zero()];
            $totals[$code]['total'] = $totals[$code]['total']->plus(CashAccountMovement::balanceFor($account));
        }

        foreach ($totals as $code => $spec) {
            $totals[$code]['total'] = $spec['total']->toScale(4, RoundingMode::HalfUp);
        }

        ksort($totals);

        return $totals;
    }

    /**
     * The GL balance of the distinct accounts mapped to the
     * given roles, each on its normal side (debits − credits
     * for debit-normal, credits − debits for credit-normal).
     * Several roles can share one account (1130) — it is
     * counted once.
     *
     * @param  list<string>  $roles
     */
    private function glBalanceForRoles(Business $business, array $roles): BigDecimal
    {
        $accountIds = [];
        /** @var array<int, ChartOfAccount> $accounts */
        $accounts = [];
        foreach ($roles as $role) {
            $account = AccountMappingResolver::accountFor($business, $role);
            if ($account === null) {
                continue;
            }
            $id = (int) $account->getKey();
            if (! isset($accountIds[$id])) {
                $accountIds[$id] = true;
                $accounts[$id] = $account;
            }
        }

        $total = BigDecimal::zero();
        foreach ($accounts as $account) {
            /** @var Collection<int, JournalEntryLine> $lines */
            $lines = JournalEntryLine::query()
                ->whereHas('entry', fn ($query) => $query->where('business_id', $business->getKey()))
                ->where('gl_account_id', $account->getKey())
                ->get(['debit', 'credit']);

            $debit = BigDecimal::zero();
            $credit = BigDecimal::zero();
            foreach ($lines as $line) {
                $debit = $debit->plus(BigDecimal::of((string) $line->debit));
                $credit = $credit->plus(BigDecimal::of((string) $line->credit));
            }

            $total = $total->plus(
                $account->normal_balance === ChartOfAccount::NORMAL_CREDIT
                    ? $credit->minus($debit)
                    : $debit->minus($credit),
            );
        }

        return $total->toScale(4, RoundingMode::HalfUp);
    }

    // -- Conditional -----------------------------------------------------

    /** @return ReportResult */
    private function warrantyClaims(Business $business, CarbonImmutable $start, CarbonImmutable $end, ?int $branchId): array
    {
        // No cost data exists on a claim (F8.15 posts no journals
        // and no stock): this report counts claims by status and
        // product and says so (plan D9).
        $query = WarrantyClaim::query()
            ->where('business_id', $business->getKey())
            ->where('created_at', '>=', $start)
            ->where('created_at', '<', $end);
        $claims = $query->orderBy('id')->get();
        $warranties = Warranty::query()
            ->where('business_id', $business->getKey())
            ->get()
            ->keyBy('id');
        $products = Product::query()->where('business_id', $business->getKey())->get()->keyBy('id');
        $productNames = $products->map(fn ($product): string => (string) $product->name_ar)->all();

        $groups = [];
        foreach ($claims as $claim) {
            $warranty = $warranties->get((int) $claim->warranty_id);
            $productId = $warranty === null ? 0 : (int) $warranty->product_id;
            $productName = $warranty === null ? '—' : $productNames[$productId] ?? (string) $productId;
            $key = (string) $claim->status.'|'.$productId;
            $groups[$key] ??= ['status' => (string) $claim->status, 'name' => $productName, 'count' => 0];
            $groups[$key]['count']++;
        }

        $rows = [];
        foreach ($groups as $group) {
            $rows[] = ['name' => $group['name'], 'status' => $group['status'], 'claim_count' => (string) $group['count']];
        }

        return [
            'columns' => $this->columns(['name', 'status', 'claim_count']),
            'rows' => $rows,
            'totals' => ['claim_count' => (string) $claims->count()],
            'note' => (string) trans('reports.note_warranty'),
        ];
    }

    // -- Anti-fraud & exception reports (F10.6) ----------------------

    /**
     * Suspicion-score weights (D11): fixed, documented, never
     * configurable and never blocking anything.
     *
     * @var array<string, int>
     */
    private const FRAUD_WEIGHTS = [
        'cancelled' => 3,
        'price_override' => 2,
        'high_discount' => 2,
        'below_cost' => 3,
        'return_no_invoice' => 2,
        'after_hours' => 1,
        'cash_variance' => 2,
        'backdated_override' => 3,
        'outside_session' => 2,
        'manual_adjustment' => 1,
        'price_cost_edit' => 1,
        'archived_merged' => 1,
        'failed_login' => 2,
    ];

    /** @return array{high_discount: int, cash_variance: BigDecimal, hours_start: string, hours_end: string} */
    private function fraudSettings(Business $business): array
    {
        /** @var BusinessSettings $settings */
        $settings = $business->settings;

        return [
            'high_discount' => (int) $settings->fraud_high_discount_percent,
            'cash_variance' => BigDecimal::of((string) $settings->fraud_cash_variance_amount),
            'hours_start' => (string) $settings->fraud_after_hours_start,
            'hours_end' => (string) $settings->fraud_after_hours_end,
        ];
    }

    private function cairoDateTime(Business $business, mixed $value): string
    {
        if ($value === null) {
            return '—';
        }

        $tz = $business->timezone ?: 'Africa/Cairo';

        return CarbonImmutable::parse((string) $value)->setTimezone($tz)->format('Y-m-d H:i');
    }

    private function isAfterHours(string $hm, string $start, string $end): bool
    {
        if ($start === $end) {
            return false;
        }

        if ($start < $end) {
            return $hm < $start || $hm >= $end;
        }

        // Overnight window (e.g. 22:00–06:00): inside is
        // t >= start OR t < end.
        return $hm >= $end && $hm < $start;
    }

    private function auditUrl(Business $business, AuditLog $log): string
    {
        return '/businesses/'.$business->getKey().'/audit/'.$log->getKey();
    }

    private function productUrl(Business $business, int $productId): string
    {
        return '/businesses/'.$business->getKey().'/products/'.$productId;
    }

    /** @return ReportResult */
    private function fraudCancelledInvoices(Business $business, CarbonImmutable $start, CarbonImmutable $end, ?int $branchId): array
    {
        $query = SalesInvoice::query()
            ->where('business_id', $business->getKey())
            ->where('status', SalesInvoice::STATUS_CANCELLED)
            ->where('cancelled_at', '>=', $start)
            ->where('cancelled_at', '<', $end);

        if ($branchId !== null) {
            $query->where('branch_id', $branchId);
        }

        $invoices = $query->orderBy('id')->get();
        $customers = Customer::query()->where('business_id', $business->getKey())->get()->keyBy('id');
        $customerNames = $customers->map(fn (Customer $customer): string => (string) $customer->name)->all();
        $names = $this->userNames($invoices->map(fn (SalesInvoice $inv): ?int => $inv->cancelled_by)->filter()->unique()->values()->all());

        $rows = [];
        $total = BigDecimal::zero();
        foreach ($invoices as $invoice) {
            $total = $total->plus(BigDecimal::of((string) $invoice->total_amount));
            $rows[] = [
                'name' => (string) $invoice->document_number,
                'customer' => $customerNames[(int) $invoice->customer_id] ?? (string) $invoice->customer_id,
                'total_amount' => $this->str(BigDecimal::of((string) $invoice->total_amount)),
                'cancelled_by' => $invoice->cancelled_by === null ? '—' : ($names[(int) $invoice->cancelled_by] ?? '—'),
                'reason' => (string) ($invoice->cancel_reason ?? '—'),
                'cancelled_at' => $this->cairoDateTime($business, $invoice->cancelled_at),
                'user_id' => $invoice->cancelled_by === null ? null : (int) $invoice->cancelled_by,
                'url' => $this->invoiceUrl($business, $invoice),
            ];
        }

        return [
            'columns' => $this->columns(['name', 'customer', 'total_amount', 'cancelled_by', 'reason', 'cancelled_at']),
            'rows' => $rows,
            'totals' => ['total_amount' => $this->str($total)],
            'note' => (string) trans('reports.note_point_in_time'),
        ];
    }

    /** @return ReportResult */
    private function fraudDiscountsByCashier(Business $business, CarbonImmutable $start, CarbonImmutable $end, ?int $branchId): array
    {
        $threshold = $this->fraudSettings($business)['high_discount'];
        $invoices = $this->postedInvoices($business, $start, $end, $branchId);
        $lines = $this->invoiceLines($invoices);
        $products = Product::query()->where('business_id', $business->getKey())->get()->keyBy('id');
        $productNames = $products->map(fn (Product $product): string => (string) $product->name_ar)->all();
        $invoiceById = $invoices->keyBy('id');
        $names = $this->userNames($invoices->map(fn (SalesInvoice $inv): ?int => $inv->created_by)->filter()->unique()->values()->all());

        $rows = [];
        $total = BigDecimal::zero();
        foreach ($lines as $line) {
            if (BigDecimal::of((string) $line->discount_percent)->isLessThan(BigDecimal::of((string) $threshold))) {
                continue;
            }
            $discount = BigDecimal::of((string) $line->discount_amount)->plus(BigDecimal::of((string) $line->allocated_discount_amount));
            $total = $total->plus($discount);
            $invoice = $invoiceById->get((int) $line->sales_invoice_id);
            $rows[] = [
                'invoice_number' => $invoice === null ? '—' : (string) $invoice->document_number,
                'cashier' => $invoice === null ? '—' : ($names[(int) $invoice->created_by] ?? '—'),
                'name' => $productNames[(int) $line->product_id] ?? (string) $line->product_id,
                'discount_percent' => $this->str(BigDecimal::of((string) $line->discount_percent)),
                'discount_amount' => $this->str($discount->toScale(4, RoundingMode::HalfUp)),
                'user_id' => $invoice === null || $invoice->created_by === null ? null : (int) $invoice->created_by,
                'url' => $invoice === null ? null : $this->invoiceUrl($business, $invoice),
            ];
        }

        usort($rows, fn (array $a, array $b): int => strcmp((string) $a['cashier'], (string) $b['cashier']) ?: strcmp((string) $a['invoice_number'], (string) $b['invoice_number']));

        return [
            'columns' => $this->columns(['invoice_number', 'cashier', 'name', 'discount_percent', 'discount_amount']),
            'rows' => $rows,
            'totals' => ['discount_amount' => $this->str($total)],
            'note' => (string) trans('reports.note_fraud_high_discount', ['percent' => (string) $threshold]),
        ];
    }

    /** @return ReportResult */
    private function fraudPriceOverrides(Business $business, CarbonImmutable $start, CarbonImmutable $end, ?int $branchId): array
    {
        $requests = ApprovalRequest::query()
            ->where('business_id', $business->getKey())
            ->where('action', PriceApprovalService::ACTION_PRICE_OVERRIDE)
            ->where('status', ApprovalRequest::STATUS_APPROVED)
            ->where('decided_at', '>=', $start)
            ->where('decided_at', '<', $end)
            ->orderBy('id')
            ->get();

        $invoiceIds = $requests->map(fn (ApprovalRequest $req): int => (int) $req->approvable_id)->unique()->values()->all();
        $invoices = SalesInvoice::query()->whereIn('id', $invoiceIds)->get()->keyBy('id');
        $names = $this->userNames($requests->map(fn (ApprovalRequest $req): int => $req->maker_user_id)->merge($requests->map(fn (ApprovalRequest $req): ?int => $req->checker_user_id))->filter()->unique()->values()->all());

        $rows = [];
        $total = BigDecimal::zero();
        foreach ($requests as $request) {
            $invoice = $invoices->get((int) $request->approvable_id);
            if ($branchId !== null && ($invoice === null || (int) $invoice->branch_id !== $branchId)) {
                continue;
            }
            $total = $total->plus(BigDecimal::of((string) $request->amount));
            $rows[] = [
                'name' => $invoice === null ? '—' : (string) $invoice->document_number,
                'requested_by' => $names[(int) $request->maker_user_id] ?? '—',
                'approved_by' => $request->checker_user_id === null ? '—' : ($names[(int) $request->checker_user_id] ?? '—'),
                'amount' => $this->str(BigDecimal::of((string) $request->amount)),
                'reason' => (string) ($request->reason ?? '—'),
                'decided_at' => $this->cairoDateTime($business, $request->decided_at),
                'user_id' => (int) $request->maker_user_id,
                'url' => $invoice === null ? null : $this->invoiceUrl($business, $invoice),
            ];
        }

        return [
            'columns' => $this->columns(['name', 'requested_by', 'approved_by', 'amount', 'reason', 'decided_at']),
            'rows' => $rows,
            'totals' => ['amount' => $this->str($total)],
            'note' => (string) trans('reports.note_fraud_no_branch'),
        ];
    }

    /** @return ReportResult */
    private function fraudBelowCostSales(Business $business, CarbonImmutable $start, CarbonImmutable $end, ?int $branchId): array
    {
        $invoices = $this->postedInvoices($business, $start, $end, $branchId);
        $lines = $this->invoiceLines($invoices);
        $products = Product::query()->where('business_id', $business->getKey())->get()->keyBy('id');
        $productNames = $products->map(fn (Product $product): string => (string) $product->name_ar)->all();
        $invoiceById = $invoices->keyBy('id');
        $names = $this->userNames($invoices->map(fn (SalesInvoice $inv): ?int => $inv->created_by)->filter()->unique()->values()->all());

        $rows = [];
        $lossTotal = BigDecimal::zero();
        foreach ($lines as $line) {
            $net = BigDecimal::of((string) $line->line_total)->minus(BigDecimal::of((string) $line->tax_amount));
            $cost = BigDecimal::of((string) $line->cost_snapshot)->multipliedBy(BigDecimal::of((string) $line->base_quantity));
            if ($net->isGreaterThanOrEqualTo($cost)) {
                continue;
            }
            $loss = $cost->minus($net);
            $lossTotal = $lossTotal->plus($loss);
            $invoice = $invoiceById->get((int) $line->sales_invoice_id);
            $rows[] = [
                'invoice_number' => $invoice === null ? '—' : (string) $invoice->document_number,
                'cashier' => $invoice === null ? '—' : ($names[(int) $invoice->created_by] ?? '—'),
                'name' => $productNames[(int) $line->product_id] ?? (string) $line->product_id,
                'quantity' => $this->qty(BigDecimal::of((string) $line->base_quantity)),
                'net_amount' => $this->str($net->toScale(4, RoundingMode::HalfUp)),
                'cost_amount' => $this->str($cost->toScale(4, RoundingMode::HalfUp)),
                'loss_amount' => $this->str($loss->toScale(4, RoundingMode::HalfUp)),
                'user_id' => $invoice === null || $invoice->created_by === null ? null : (int) $invoice->created_by,
                'url' => $invoice === null ? null : $this->invoiceUrl($business, $invoice),
            ];
        }

        return [
            'columns' => $this->columns(['invoice_number', 'cashier', 'name', 'quantity', 'net_amount', 'cost_amount', 'loss_amount']),
            'rows' => $rows,
            'totals' => ['loss_amount' => $this->str($lossTotal)],
            'note' => (string) trans('reports.note_accrual'),
        ];
    }

    /** @return ReportResult */
    private function fraudReturnsWithoutInvoice(Business $business, CarbonImmutable $start, CarbonImmutable $end, ?int $branchId): array
    {
        $query = SalesReturn::query()
            ->where('business_id', $business->getKey())
            ->whereNull('sales_invoice_id')
            ->where('created_at', '>=', $start)
            ->where('created_at', '<', $end);

        if ($branchId !== null) {
            $query->where('branch_id', $branchId);
        }

        $returns = $query->orderBy('id')->get();
        $customers = Customer::query()->where('business_id', $business->getKey())->get()->keyBy('id');
        $customerNames = $customers->map(fn (Customer $customer): string => (string) $customer->name)->all();

        $rows = [];
        $total = BigDecimal::zero();
        foreach ($returns as $ret) {
            $total = $total->plus(BigDecimal::of((string) $ret->total_amount));
            $rows[] = [
                'name' => (string) $ret->document_number,
                'customer' => $customerNames[(int) $ret->customer_id] ?? (string) $ret->customer_id,
                'status' => (string) $ret->status,
                'reason' => (string) ($ret->reason ?? '—'),
                'total_amount' => $this->str(BigDecimal::of((string) $ret->total_amount)),
                'created_at' => $this->cairoDateTime($business, $ret->created_at),
                'user_id' => $ret->created_by === null ? null : (int) $ret->created_by,
                'url' => '/businesses/'.$business->getKey().'/sales/returns/'.$ret->getKey(),
            ];
        }

        return [
            'columns' => $this->columns(['name', 'customer', 'status', 'reason', 'total_amount', 'created_at']),
            'rows' => $rows,
            'totals' => ['total_amount' => $this->str($total)],
            'note' => (string) trans('reports.note_point_in_time'),
        ];
    }

    /** @return ReportResult */
    private function fraudAfterHours(Business $business, CarbonImmutable $start, CarbonImmutable $end, ?int $branchId): array
    {
        $tz = $business->timezone ?: 'Africa/Cairo';
        $settings = $this->fraudSettings($business);
        $windowStart = $settings['hours_start'];
        $windowEnd = $settings['hours_end'];

        $isOutside = fn (mixed $createdAt): bool => $createdAt === null
            ? false
            : $this->isAfterHours(CarbonImmutable::parse((string) $createdAt)->setTimezone($tz)->format('H:i'), $windowStart, $windowEnd);

        $rows = [];

        $invoiceQuery = SalesInvoice::query()
            ->where('business_id', $business->getKey())
            ->where('status', SalesInvoice::STATUS_POSTED)
            ->where('created_at', '>=', $start)
            ->where('created_at', '<', $end);
        if ($branchId !== null) {
            $invoiceQuery->where('branch_id', $branchId);
        }
        $invoices = $invoiceQuery->orderBy('id')->get();
        $names = $this->userNames($invoices->map(fn (SalesInvoice $inv): ?int => $inv->created_by)->filter()->unique()->values()->all());
        foreach ($invoices as $invoice) {
            if (! $isOutside($invoice->created_at)) {
                continue;
            }
            $rows[] = [
                'created_at' => $this->cairoDateTime($business, $invoice->created_at),
                'kind' => (string) trans('reports.fraud_kind_sale'),
                'name' => (string) $invoice->document_number,
                'user' => $invoice->created_by === null ? '—' : ($names[(int) $invoice->created_by] ?? '—'),
                'amount' => $this->str(BigDecimal::of((string) $invoice->total_amount)),
                'user_id' => $invoice->created_by === null ? null : (int) $invoice->created_by,
                'url' => $this->invoiceUrl($business, $invoice),
            ];
        }

        $paymentQuery = Payment::query()
            ->where('business_id', $business->getKey())
            ->where('status', Payment::STATUS_POSTED)
            ->where('created_at', '>=', $start)
            ->where('created_at', '<', $end);
        if ($branchId !== null) {
            $paymentQuery->where('branch_id', $branchId);
        }
        $payments = $paymentQuery->orderBy('id')->get();
        $paymentNames = $this->userNames($payments->map(fn (Payment $pay): ?int => $pay->created_by)->filter()->unique()->values()->all());
        foreach ($payments as $payment) {
            if (! $isOutside($payment->created_at)) {
                continue;
            }
            $rows[] = [
                'created_at' => $this->cairoDateTime($business, $payment->created_at),
                'kind' => (string) trans('reports.fraud_kind_payment'),
                'name' => (string) $payment->document_number,
                'user' => $payment->created_by === null ? '—' : ($paymentNames[(int) $payment->created_by] ?? '—'),
                'amount' => $this->str(BigDecimal::of((string) $payment->total_amount)),
                'user_id' => $payment->created_by === null ? null : (int) $payment->created_by,
                'url' => '/businesses/'.$business->getKey().'/payments/'.$payment->getKey(),
            ];
        }

        $purchaseQuery = PurchaseInvoice::query()
            ->where('business_id', $business->getKey())
            ->where('status', PurchaseInvoice::STATUS_POSTED)
            ->where('created_at', '>=', $start)
            ->where('created_at', '<', $end);
        if ($branchId !== null) {
            $purchaseQuery->where('branch_id', $branchId);
        }
        $purchases = $purchaseQuery->orderBy('id')->get();
        $purchaseNames = $this->userNames($purchases->map(fn (PurchaseInvoice $inv): ?int => $inv->created_by)->filter()->unique()->values()->all());
        foreach ($purchases as $purchase) {
            if (! $isOutside($purchase->created_at)) {
                continue;
            }
            $rows[] = [
                'created_at' => $this->cairoDateTime($business, $purchase->created_at),
                'kind' => (string) trans('reports.fraud_kind_purchase'),
                'name' => (string) $purchase->document_number,
                'user' => $purchase->created_by === null ? '—' : ($purchaseNames[(int) $purchase->created_by] ?? '—'),
                'amount' => $this->str(BigDecimal::of((string) $purchase->total_amount)),
                'user_id' => $purchase->created_by === null ? null : (int) $purchase->created_by,
                'url' => $this->purchaseUrl($business, $purchase),
            ];
        }

        usort($rows, fn (array $a, array $b): int => strcmp((string) $a['created_at'], (string) $b['created_at']));

        $amountTotal = BigDecimal::zero();
        foreach ($rows as $row) {
            $amountTotal = $amountTotal->plus(BigDecimal::of((string) $row['amount']));
        }

        return [
            'columns' => $this->columns(['created_at', 'kind', 'name', 'user', 'amount']),
            'rows' => $rows,
            'totals' => ['amount' => $this->str($amountTotal)],
            'note' => (string) trans('reports.note_fraud_after_hours', ['start' => $windowStart, 'end' => $windowEnd]),
        ];
    }

    /** @return ReportResult */
    private function fraudCashVariances(Business $business, CarbonImmutable $start, CarbonImmutable $end, ?int $branchId): array
    {
        $threshold = $this->fraudSettings($business)['cash_variance'];

        $query = CashSession::query()
            ->where('business_id', $business->getKey())
            ->where('status', CashSession::STATUS_LOCKED)
            ->where('closed_at', '>=', $start)
            ->where('closed_at', '<', $end);
        if ($branchId !== null) {
            $query->where('branch_id', $branchId);
        }

        $sessions = $query->orderBy('id')->get();
        $accounts = CashAccount::query()->where('business_id', $business->getKey())->get()->keyBy('id');
        $names = $this->userNames($sessions->map(fn (CashSession $s): ?int => $s->closed_by ?? $s->current_holder_id)->filter()->unique()->values()->all());

        $rows = [];
        $total = BigDecimal::zero();
        foreach ($sessions as $session) {
            $variance = BigDecimal::of((string) ($session->variance ?? '0'));
            if ($variance->abs()->isLessThan($threshold)) {
                continue;
            }
            $total = $total->plus($variance);
            $account = $accounts->get((int) $session->cash_account_id);
            $holderId = $session->closed_by ?? $session->current_holder_id;
            $rows[] = [
                'name' => (string) $session->session_number,
                'account' => $account === null ? '—' : (string) ($account->name_ar ?? $account->name_en),
                'holder' => $holderId === null ? '—' : ($names[(int) $holderId] ?? '—'),
                'expected_amount' => $this->str(BigDecimal::of((string) ($session->expected_closing ?? '0'))),
                'counted_amount' => $this->str(BigDecimal::of((string) ($session->counted_closing ?? '0'))),
                'variance' => $this->str($variance->toScale(4, RoundingMode::HalfUp)),
                'user_id' => $holderId === null ? null : (int) $holderId,
                'url' => '/businesses/'.$business->getKey().'/cash-accounts/'.$session->cash_account_id.'/sessions/'.$session->getKey(),
            ];
        }

        return [
            'columns' => $this->columns(['name', 'account', 'holder', 'expected_amount', 'counted_amount', 'variance']),
            'rows' => $rows,
            'totals' => ['variance' => $this->str($total)],
            'note' => (string) trans('reports.note_fraud_cash_variance', ['amount' => $this->str($threshold)]),
        ];
    }

    /** @return ReportResult */
    private function fraudReversalsAfterClose(Business $business, CarbonImmutable $start, CarbonImmutable $end): array
    {
        // The honest source is the audit: one row per backdated
        // posting attempted after a close was locked (D8). Audit
        // rows carry no branch, so this report is business-wide.
        $logs = AuditLog::query()
            ->where('business_id', $business->getKey())
            ->where('action', 'day_close.backdated_override')
            ->where('created_at', '>=', $start)
            ->where('created_at', '<', $end)
            ->orderBy('id')
            ->get();

        $names = $this->userNames($logs->map(fn (AuditLog $log): ?int => $log->user_id)->filter()->unique()->values()->all());

        $rows = [];
        foreach ($logs as $log) {
            /** @var array<string, mixed> $changes */
            $changes = is_array($log->changes) ? $log->changes : [];
            $rows[] = [
                'name' => (string) ($changes['date'] ?? '—'),
                'user' => $log->user_id === null ? '—' : ($names[(int) $log->user_id] ?? '—'),
                'created_at' => $this->cairoDateTime($business, $log->created_at),
                'user_id' => $log->user_id === null ? null : (int) $log->user_id,
                'url' => $log->auditable_id === null ? null : '/businesses/'.$business->getKey().'/day-closes/'.$log->auditable_id,
            ];
        }

        return [
            'columns' => $this->columns(['name', 'user', 'created_at']),
            'rows' => $rows,
            'totals' => [],
            'note' => (string) trans('reports.note_fraud_reversals'),
        ];
    }

    /** @return ReportResult */
    private function fraudOutsideSession(Business $business, CarbonImmutable $start, CarbonImmutable $end, ?int $branchId): array
    {
        $accounts = CashAccount::query()
            ->where('business_id', $business->getKey())
            ->where('type', CashAccount::TYPE_CASHBOX)
            ->get();

        $accountIds = $accounts->map(fn (CashAccount $a): int => (int) $a->getKey())->all();
        $accountNames = $accounts->map(fn (CashAccount $a): string => (string) ($a->name_ar ?? $a->name_en))->all();

        if ($accountIds === []) {
            return [
                'columns' => $this->columns(['created_at', 'account', 'kind', 'source', 'amount', 'user']),
                'rows' => [],
                'totals' => ['amount' => '0.0000'],
                'note' => (string) trans('reports.note_fraud_no_session'),
            ];
        }

        $sessions = CashSession::query()
            ->where('business_id', $business->getKey())
            ->whereIn('cash_account_id', $accountIds)
            ->orderBy('id')
            ->get()
            ->groupBy(fn (CashSession $s): int => (int) $s->cash_account_id);

        $movementQuery = CashAccountMovement::query()
            ->where('business_id', $business->getKey())
            ->whereIn('cash_account_id', $accountIds)
            ->where('transaction_at', '>=', $start)
            ->where('transaction_at', '<', $end);
        if ($branchId !== null) {
            $movementQuery->where('branch_id', $branchId);
        }
        $movements = $movementQuery->orderBy('id')->get();
        $names = $this->userNames($movements->map(fn (CashAccountMovement $m): ?int => $m->created_by)->filter()->unique()->values()->all());

        $rows = [];
        $total = BigDecimal::zero();
        foreach ($movements as $movement) {
            $at = $movement->transaction_at;
            $covered = false;
            /** @var Collection<int, CashSession> $accountSessions */
            $accountSessions = $sessions->get((int) $movement->cash_account_id, new Collection([]));
            foreach ($accountSessions as $session) {
                $opened = $session->opened_at;
                $closed = $session->closed_at;
                if ($at->greaterThanOrEqualTo($opened) && ($closed === null || $at->lessThanOrEqualTo($closed))) {
                    $covered = true;
                    break;
                }
            }
            if ($covered) {
                continue;
            }
            $amount = BigDecimal::of((string) $movement->signed_amount);
            $total = $total->plus($amount);
            $rows[] = [
                'created_at' => $this->cairoDateTime($business, $movement->transaction_at),
                'account' => $accountNames[(int) $movement->cash_account_id] ?? '—',
                'kind' => (string) $movement->movement_type,
                'source' => trim((string) $movement->source_type.' '.(string) ($movement->source_number ?? '')),
                'amount' => $this->str($amount->toScale(4, RoundingMode::HalfUp)),
                'user' => $movement->created_by === null ? '—' : ($names[(int) $movement->created_by] ?? '—'),
                'user_id' => $movement->created_by === null ? null : (int) $movement->created_by,
                'url' => '/businesses/'.$business->getKey().'/cash-accounts/'.$movement->cash_account_id,
            ];
        }

        return [
            'columns' => $this->columns(['created_at', 'account', 'kind', 'source', 'amount', 'user']),
            'rows' => $rows,
            'totals' => ['amount' => $this->str($total)],
            'note' => (string) trans('reports.note_fraud_no_session'),
        ];
    }

    /** @return ReportResult */
    private function fraudManualStockAdjustments(Business $business, CarbonImmutable $start, CarbonImmutable $end, ?int $branchId): array
    {
        $movements = StockMovement::query()
            ->where('business_id', $business->getKey())
            ->whereIn('movement_type', [StockMovement::TYPE_ADJUSTMENT_IN, StockMovement::TYPE_ADJUSTMENT_OUT, StockMovement::TYPE_COUNT_ADJUSTMENT])
            ->where('created_at', '>=', $start)
            ->where('created_at', '<', $end)
            ->orderBy('id')
            ->get();

        $warehouses = Warehouse::query()->where('business_id', $business->getKey())->get()->keyBy('id');
        $products = Product::query()->where('business_id', $business->getKey())->get()->keyBy('id');
        $productNames = $products->map(fn (Product $product): string => (string) $product->name_ar)->all();
        $names = $this->userNames($movements->map(fn (StockMovement $m): ?int => $m->created_by)->filter()->unique()->values()->all());

        $rows = [];
        foreach ($movements as $movement) {
            $warehouse = $warehouses->get((int) $movement->warehouse_id);
            if ($branchId !== null && ($warehouse === null || (int) $warehouse->branch_id !== $branchId)) {
                continue;
            }
            $rows[] = [
                'created_at' => $this->cairoDateTime($business, $movement->created_at),
                'warehouse' => $warehouse === null ? '—' : (string) $warehouse->name,
                'name' => $productNames[(int) $movement->product_id] ?? (string) $movement->product_id,
                'quantity' => $this->qty(BigDecimal::of((string) $movement->base_quantity)),
                'unit_cost' => $this->str(BigDecimal::of((string) ($movement->unit_cost ?? '0'))),
                'user' => $movement->created_by === null ? '—' : ($names[(int) $movement->created_by] ?? '—'),
                'source' => trim((string) $movement->source_type.' '.(string) ($movement->source_number ?? '')),
                'user_id' => $movement->created_by === null ? null : (int) $movement->created_by,
                'url' => $this->productUrl($business, (int) $movement->product_id),
            ];
        }

        return [
            'columns' => $this->columns(['created_at', 'warehouse', 'name', 'quantity', 'unit_cost', 'user', 'source']),
            'rows' => $rows,
            'totals' => [],
            'note' => (string) trans('reports.note_point_in_time'),
        ];
    }

    /** @return ReportResult */
    private function fraudPriceCostEdits(Business $business, CarbonImmutable $start, CarbonImmutable $end): array
    {
        // Three value sources, all business-scoped, none branch
        // scoped: the price-history table, the cost-adjustment /
        // cost-correction models, and the supplier-price audit rows.
        $products = Product::query()->where('business_id', $business->getKey())->get()->keyBy('id');
        $productNames = $products->map(fn (Product $product): string => (string) $product->name_ar)->all();

        $rows = [];

        $history = PriceHistory::query()
            ->where('business_id', $business->getKey())
            ->where('created_at', '>=', $start)
            ->where('created_at', '<', $end)
            ->orderBy('id')
            ->get();
        $historyNames = $this->userNames($history->map(fn (PriceHistory $h): ?int => $h->changed_by)->filter()->unique()->values()->all());
        foreach ($history as $entry) {
            $rows[] = [
                'created_at' => $this->cairoDateTime($business, $entry->created_at),
                'source' => (string) trans('reports.fraud_source_price_history'),
                'name' => $productNames[(int) $entry->product_id] ?? (string) $entry->product_id,
                'old_value' => (string) ($entry->old_value ?? '—'),
                'new_value' => (string) ($entry->new_value ?? '—'),
                'user' => $entry->changed_by === null ? '—' : ($historyNames[(int) $entry->changed_by] ?? '—'),
                'reason' => (string) ($entry->reason ?? '—'),
                'user_id' => $entry->changed_by === null ? null : (int) $entry->changed_by,
                'url' => $this->productUrl($business, (int) $entry->product_id),
            ];
        }

        $adjustments = StockCostAdjustment::query()
            ->where('business_id', $business->getKey())
            ->where('created_at', '>=', $start)
            ->where('created_at', '<', $end)
            ->orderBy('id')
            ->get();
        $corrections = StockCostCorrection::query()
            ->where('business_id', $business->getKey())
            ->where('created_at', '>=', $start)
            ->where('created_at', '<', $end)
            ->orderBy('id')
            ->get();
        $costActorIds = $adjustments->map(fn (StockCostAdjustment $a): ?int => $a->created_by)
            ->merge($corrections->map(fn (StockCostCorrection $c): ?int => $c->created_by))
            ->filter()->unique()->values()->all();
        $costActorNames = $this->userNames($costActorIds);
        foreach ($adjustments as $adjustment) {
            $rows[] = [
                'created_at' => $this->cairoDateTime($business, $adjustment->created_at),
                'source' => (string) trans('reports.fraud_source_cost_adjustment'),
                'name' => $productNames[(int) $adjustment->product_id] ?? (string) $adjustment->product_id,
                'old_value' => $this->str(BigDecimal::of((string) $adjustment->old_average_cost)),
                'new_value' => $this->str(BigDecimal::of((string) $adjustment->new_average_cost)),
                'user' => $adjustment->created_by === null ? '—' : ($costActorNames[(int) $adjustment->created_by] ?? '—'),
                'reason' => (string) ($adjustment->notes ?? '—'),
                'user_id' => $adjustment->created_by === null ? null : (int) $adjustment->created_by,
                'url' => $this->productUrl($business, (int) $adjustment->product_id),
            ];
        }

        foreach ($corrections as $correction) {
            $rows[] = [
                'created_at' => $this->cairoDateTime($business, $correction->created_at),
                'source' => (string) trans('reports.fraud_source_cost_correction'),
                'name' => $productNames[(int) $correction->product_id] ?? (string) $correction->product_id,
                'old_value' => $this->str(BigDecimal::of((string) $correction->provisional_cost)),
                'new_value' => $this->str(BigDecimal::of((string) $correction->actual_cost)),
                'user' => $correction->created_by === null ? '—' : ($costActorNames[(int) $correction->created_by] ?? '—'),
                'reason' => (string) trans('reports.fraud_correction_qty', ['qty' => $this->qty(BigDecimal::of((string) $correction->quantity))]),
                'user_id' => $correction->created_by === null ? null : (int) $correction->created_by,
                'url' => $this->productUrl($business, (int) $correction->product_id),
            ];
        }

        $auditRows = AuditLog::query()
            ->where('business_id', $business->getKey())
            ->where('action', 'purchasing.supplier_price_updated')
            ->where('created_at', '>=', $start)
            ->where('created_at', '<', $end)
            ->orderBy('id')
            ->get();
        $supplierIds = [];
        foreach ($auditRows as $log) {
            /** @var array<string, mixed> $changes */
            $changes = is_array($log->changes) ? $log->changes : [];
            if (isset($changes['supplier_id'])) {
                $supplierIds[] = (int) $changes['supplier_id'];
            }
        }
        $suppliers = Supplier::query()->whereIn('id', array_values(array_unique($supplierIds)))->get()->keyBy('id');
        $supplierNames = $suppliers->map(fn (Supplier $s): string => (string) $s->name)->all();
        $auditNames = $this->userNames($auditRows->map(fn (AuditLog $log): ?int => $log->user_id)->filter()->unique()->values()->all());
        foreach ($auditRows as $log) {
            /** @var array<string, mixed> $changes */
            $changes = is_array($log->changes) ? $log->changes : [];
            $supplierId = isset($changes['supplier_id']) ? (int) $changes['supplier_id'] : 0;
            $rows[] = [
                'created_at' => $this->cairoDateTime($business, $log->created_at),
                'source' => (string) trans('reports.fraud_source_supplier_price'),
                'name' => $supplierNames[$supplierId] ?? (string) $supplierId,
                'old_value' => '—',
                'new_value' => '—',
                'user' => $log->user_id === null ? '—' : ($auditNames[(int) $log->user_id] ?? '—'),
                'reason' => '—',
                'user_id' => $log->user_id === null ? null : (int) $log->user_id,
                'url' => $this->auditUrl($business, $log),
            ];
        }

        usort($rows, fn (array $a, array $b): int => strcmp((string) $a['created_at'], (string) $b['created_at']));

        return [
            'columns' => $this->columns(['created_at', 'source', 'name', 'old_value', 'new_value', 'user', 'reason']),
            'rows' => $rows,
            'totals' => [],
            'note' => (string) trans('reports.note_fraud_price_edits'),
        ];
    }

    /** @return ReportResult */
    private function fraudArchivedProducts(Business $business, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $logs = AuditLog::query()
            ->where('business_id', $business->getKey())
            ->whereIn('action', ['products.archived', 'products.merged'])
            ->where('created_at', '>=', $start)
            ->where('created_at', '<', $end)
            ->orderBy('id')
            ->get();

        $productIds = $logs->map(fn (AuditLog $log): int => (int) $log->auditable_id)->unique()->values()->all();
        $products = Product::query()->whereIn('id', $productIds)->get()->keyBy('id');
        $productNames = $products->map(fn (Product $product): string => (string) $product->name_ar)->all();
        $names = $this->userNames($logs->map(fn (AuditLog $log): ?int => $log->user_id)->filter()->unique()->values()->all());

        $rows = [];
        foreach ($logs as $log) {
            $rows[] = [
                'created_at' => $this->cairoDateTime($business, $log->created_at),
                'name' => $productNames[(int) $log->auditable_id] ?? (string) $log->auditable_id,
                'action' => $log->action === 'products.merged'
                    ? (string) trans('reports.fraud_action_merged')
                    : (string) trans('reports.fraud_action_archived'),
                'user' => $log->user_id === null ? '—' : ($names[(int) $log->user_id] ?? '—'),
                'user_id' => $log->user_id === null ? null : (int) $log->user_id,
                'url' => $this->auditUrl($business, $log),
            ];
        }

        return [
            'columns' => $this->columns(['created_at', 'name', 'action', 'user']),
            'rows' => $rows,
            'totals' => [],
            'note' => (string) trans('reports.note_fraud_no_branch'),
        ];
    }

    /** @return ReportResult */
    private function fraudFailedLogins(Business $business, CarbonImmutable $start, CarbonImmutable $end): array
    {
        // Auth audit rows carry no business_id (D7): attribute by
        // email — only attempts against an account that belongs to
        // this business are shown; unknown emails are excluded.
        $memberUserIds = BusinessMember::query()
            ->where('business_id', $business->getKey())
            ->pluck('user_id')
            ->map(fn ($id): int => (int) $id)
            ->all();
        $members = User::query()->whereIn('id', $memberUserIds)->get()->keyBy('email');
        $emailToUser = $members->map(fn (User $user): int => (int) $user->getKey())->all();

        // Auth rows carry business_id NULL (D7): the TenantScope
        // would narrow this read to the request's business and
        // hide them all, so it is lifted here — attribution is
        // by email against this business's members only.
        $logs = AuditLog::query()
            ->withoutGlobalScope(TenantScope::class)
            ->whereIn('action', ['auth.login_failed', 'auth.login_locked'])
            ->where('created_at', '>=', $start)
            ->where('created_at', '<', $end)
            ->orderBy('id')
            ->get();

        $rows = [];
        foreach ($logs as $log) {
            /** @var array<string, mixed> $changes */
            $changes = is_array($log->changes) ? $log->changes : [];
            /** @var array<string, mixed>|null $emailChange */
            $emailChange = isset($changes['email']) && is_array($changes['email']) ? $changes['email'] : null;
            $email = $emailChange === null ? null : (string) ($emailChange['new'] ?? '');
            if ($email === null || $email === '' || ! isset($emailToUser[$email])) {
                continue;
            }
            $rows[] = [
                'created_at' => $this->cairoDateTime($business, $log->created_at),
                'email' => $email,
                'event' => $log->action === 'auth.login_locked'
                    ? (string) trans('reports.fraud_event_locked')
                    : (string) trans('reports.fraud_event_failed'),
                'ip_address' => (string) ($log->ip_address ?? '—'),
                'user_id' => $emailToUser[$email],
                'url' => $this->auditUrl($business, $log),
            ];
        }

        return [
            'columns' => $this->columns(['created_at', 'email', 'event', 'ip_address']),
            'rows' => $rows,
            'totals' => [],
            'note' => (string) trans('reports.note_fraud_logins'),
        ];
    }

    /** @return ReportResult */
    private function fraudSuspicionScores(Business $business, CarbonImmutable $start, CarbonImmutable $end, ?int $branchId, bool $canProfit): array
    {
        // Aggregate, not a new source (D11/D13/D14): reuse the
        // other fraud runners for the same period/branch and sum
        // the fixed weights per user. Rows without a user are
        // skipped; below-cost is excluded without view_profit.
        $sources = [
            [$this->fraudCancelledInvoices($business, $start, $end, $branchId), 'cancelled', 'count_cancelled'],
            [$this->fraudDiscountsByCashier($business, $start, $end, $branchId), 'high_discount', 'count_discounts'],
            [$this->fraudPriceOverrides($business, $start, $end, $branchId), 'price_override', 'count_overrides'],
            [$this->fraudReturnsWithoutInvoice($business, $start, $end, $branchId), 'return_no_invoice', 'count_returns'],
            [$this->fraudAfterHours($business, $start, $end, $branchId), 'after_hours', 'count_after_hours'],
            [$this->fraudCashVariances($business, $start, $end, $branchId), 'cash_variance', 'count_variances'],
            [$this->fraudReversalsAfterClose($business, $start, $end), 'backdated_override', 'count_reversals'],
            [$this->fraudOutsideSession($business, $start, $end, $branchId), 'outside_session', 'count_outside_session'],
            [$this->fraudManualStockAdjustments($business, $start, $end, $branchId), 'manual_adjustment', 'count_adjustments'],
            [$this->fraudPriceCostEdits($business, $start, $end), 'price_cost_edit', 'count_price_edits'],
            [$this->fraudArchivedProducts($business, $start, $end), 'archived_merged', 'count_archived'],
            [$this->fraudFailedLogins($business, $start, $end), 'failed_login', 'count_logins'],
        ];

        if ($canProfit) {
            $sources[] = [$this->fraudBelowCostSales($business, $start, $end, $branchId), 'below_cost', 'count_below_cost'];
        }

        /** @var array<int, array<string, int>> $counts */
        $counts = [];
        foreach ($sources as [$result, $weightKey, $countColumn]) {
            $weight = self::FRAUD_WEIGHTS[$weightKey];
            /** @var list<array<string, mixed>> $sourceRows */
            $sourceRows = $result['rows'];
            foreach ($sourceRows as $row) {
                if (! isset($row['user_id']) || ! is_int($row['user_id'])) {
                    continue;
                }
                $userId = $row['user_id'];
                $counts[$userId] ??= ['score' => 0, 'total' => 0];
                $counts[$userId][$countColumn] = ($counts[$userId][$countColumn] ?? 0) + 1;
                $counts[$userId]['score'] += $weight;
                $counts[$userId]['total']++;
            }
        }

        $names = $this->userNames(array_keys($counts));
        $countColumns = ['count_cancelled', 'count_overrides', 'count_discounts', 'count_below_cost', 'count_returns', 'count_after_hours', 'count_variances', 'count_reversals', 'count_outside_session', 'count_adjustments', 'count_price_edits', 'count_archived', 'count_logins'];

        $rows = [];
        $scoreTotal = 0;
        foreach ($counts as $userId => $count) {
            $scoreTotal += $count['score'];
            $row = [
                'user' => $names[$userId] ?? (string) $userId,
                'score' => (string) $count['score'],
                'total_events' => (string) $count['total'],
            ];
            foreach ($countColumns as $column) {
                $row[$column] = (string) ($count[$column] ?? 0);
            }
            $rows[] = $row;
        }

        usort($rows, fn (array $a, array $b): int => ((int) $b['score'] <=> (int) $a['score']) ?: ((int) $b['total_events'] <=> (int) $a['total_events']));

        $note = (string) trans('reports.note_fraud_score');
        if (! $canProfit) {
            $note .= ' '.(string) trans('reports.note_fraud_score_no_profit');
        }

        return [
            'columns' => $this->columns(array_merge(['user', 'score', 'total_events'], $countColumns)),
            'rows' => $rows,
            'totals' => ['score' => (string) $scoreTotal],
            'note' => $note,
        ];
    }
}
