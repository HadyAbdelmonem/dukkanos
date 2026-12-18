<?php

declare(strict_types=1);

namespace App\Modules\Business\Services;

use App\Modules\Business\Models\Branch;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\CashAccountMovement;
use App\Modules\Business\Models\CashSession;
use App\Modules\Business\Models\Cheque;
use App\Modules\Business\Models\DayClose;
use App\Modules\Business\Models\Expense;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\Product;
use App\Modules\Identity\Models\User;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentMethod;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Purchasing\Services\SuggestedPurchaseService;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesInvoiceLine;
use App\Modules\Sales\Models\SalesReturn;
use App\Modules\Sales\Services\SalesProfitService;
use App\Shared\Dates\DisplayDate;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The executive & account-level dashboard (F10.1, E10.1): one pure
 * read-only computation over the source ledgers. Nothing here posts,
 * and every figure carries the ledger it reconciles to:
 *
 * - Net sales is ACCRUAL (posted invoices minus posted returns);
 *   collections is CASH (customer_collection movements). The two
 *   bases are labelled on the page and never added together.
 * - Gross profit reuses SalesProfitService (no second formula).
 * - Receivables/payables are point-in-time ("as of now").
 * - Account balances reuse CashAccountMovement::balanceFor, one
 *   row per account, never collapsed across currencies.
 * - Stock alerts reuse SuggestedPurchaseService (no second
 *   low-stock formula).
 *
 * Money is summed in the business base currency: each document
 * contributes its stored-currency amount × its stored
 * exchange_rate (1 for EGP documents, which is everything the
 * pilot posts today). Amounts are DECIMAL strings, half-up 4dp.
 */
final class DashboardService
{
    public function __construct(
        private readonly PermissionService $permissions,
        private readonly DayCloseService $dayCloses,
        private readonly SalesProfitService $profits,
        private readonly SuggestedPurchaseService $suggested,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function forPeriod(Business $business, string $from, string $to, ?int $branchId, User $viewer): array
    {
        [$start, $end] = $this->rangeBounds($business, $from, $to);
        $tz = $business->timezone ?: 'Africa/Cairo';
        $today = CarbonImmutable::now($tz)->toDateString();

        $invoices = $this->postedInvoices($business, $start, $end, $branchId);
        $returns = $this->postedReturns($business, $start, $end, $branchId);

        $invoiceTotal = $this->sumConverted($invoices, 'total_amount', 'exchange_rate');
        $returnTotal = $this->sumAmounts($returns, 'total_amount');
        $netSales = $invoiceTotal->minus($returnTotal)->toScale(4, RoundingMode::HalfUp);
        $invoiceCount = $invoices->count();

        $visibleIds = $this->visibleAccountIds($business, $viewer);
        $movements = $this->periodMovements($business, $start, $end, $branchId, $visibleIds);
        // Cash received from customers: allocated receipts
        // (customer_collection) AND unallocated ones
        // (customer_advance) — the RecordPaymentAction split.
        $collections = $this->sumMovements($movements, ['customer_collection', 'customer_advance']);
        $collectionsByMethod = $this->collectionsByMethod($business, $movements);

        $canProfit = $this->permissions->userCan($viewer, $business, 'sales.view_profit');
        $profit = $canProfit ? $this->grossProfit($business, $invoices) : null;

        $receivables = $this->outstandingSalesTotal($business, $branchId);
        $payables = $this->outstandingPurchaseTotal($business, $branchId);
        $expenses = $this->sumAmounts($this->periodExpenses($business, $from, $to, $branchId), 'total_amount');

        $accounts = $this->accountBalances($business, $viewer, $visibleIds);
        $flows = $this->flowsByAccount($business, $movements, $visibleIds);
        $transfers = $this->transferTotals($movements);
        $unapplied = $this->unappliedCredits($business, $branchId);
        $trend = $this->salesTrend($business, $from, $to, $branchId);
        $topProducts = $this->topProducts($business, $invoices);
        $categoryMix = $this->categoryMix($business, $invoices);
        $branches = $this->branchComparison($business, $from, $to, $start, $end, $visibleIds);
        $stockAlerts = $this->stockAlerts($business);
        $dueCheques = $this->dueCheques($business, $branchId, $today);
        $variances = $this->variances($business, $from, $to, $branchId);
        $statusCounts = $this->invoiceStatusCounts($business, $start, $end, $branchId);

        return [
            'business_id' => (int) $business->getKey(),
            'from' => $from,
            'to' => $to,
            'branch_id' => $branchId,
            'today' => $today,
            'sales' => [
                'net_sales' => $this->str($netSales),
                'invoice_count' => $invoiceCount,
                'average_invoice' => $invoiceCount === 0
                    ? '0.0000'
                    : $this->str($netSales->dividedBy($invoiceCount, 4, RoundingMode::HalfUp)),
                'refunds' => $this->str($returnTotal),
                'basis' => 'accrual',
            ],
            'collections' => [
                'total' => $this->str($collections),
                'by_method' => $collectionsByMethod,
                'basis' => 'cash',
            ],
            'receivables' => $this->str($receivables),
            'payables' => $this->str($payables),
            'expenses' => $this->str($expenses),
            'gross_profit' => $profit,
            'accounts' => $accounts,
            'flows_by_account' => $flows,
            'transfers' => $transfers,
            'unapplied_credits' => $unapplied,
            'sales_trend' => $trend,
            'invoice_status_counts' => $statusCounts,
            'top_products' => $topProducts,
            'category_mix' => $categoryMix,
            'branch_comparison' => $branches,
            'stock_alerts' => $stockAlerts,
            'due_cheques' => $dueCheques,
            'variances' => $variances,
            'drill_down_urls' => $this->drillDownUrls((int) $business->getKey(), $from, $to, $branchId),
        ];
    }

    /**
     * The UTC bounds of the inclusive Cairo date range.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable} [start, end)
     */
    private function rangeBounds(Business $business, string $from, string $to): array
    {
        [$start] = $this->dayCloses->dayBounds($business, $from);
        [, $end] = $this->dayCloses->dayBounds($business, $to);

        return [$start, $end];
    }

    /**
     * @return Collection<int, SalesInvoice>
     */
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

    /**
     * Receivables: every posted invoice ever, as one SUM. The same
     * arithmetic as SalesInvoice::outstandingAmount() (total less
     * payments and cheques, less linked returns net of what they
     * applied), rounded per invoice and converted at the invoice's
     * rate, but in the database instead of one invoice at a time —
     * loading them all and asking each one cost five queries per
     * invoice (10,000 for a shop with 2,000 invoices).
     */
    private function outstandingSalesTotal(Business $business, ?int $branchId): BigDecimal
    {
        $posted = SalesInvoice::STATUS_POSTED;
        $active = 'active';

        $sql = 'COALESCE(SUM(ROUND(('
            .'sales_invoices.total_amount'
            ." - COALESCE((SELECT SUM(payment_allocations.allocated_amount) FROM payment_allocations"
            ." WHERE payment_allocations.allocatable_type = 'sales_invoice'"
            .' AND payment_allocations.allocatable_id = CAST(sales_invoices.id AS CHAR)'
            ." AND payment_allocations.status = '{$active}'), 0)"
            .' - COALESCE((SELECT SUM(cheque_allocations.allocated_amount) FROM cheque_allocations'
            .' INNER JOIN cheques ON cheques.id = cheque_allocations.cheque_id'
            ." WHERE cheque_allocations.allocatable_type = 'sales_invoice'"
            .' AND cheque_allocations.allocatable_id = CAST(sales_invoices.id AS CHAR)'
            ." AND cheque_allocations.status = '{$active}'"
            ." AND cheques.direction = '".Cheque::DIRECTION_RECEIVED."'), 0)"
            .' - (COALESCE((SELECT SUM(sales_returns.total_amount) FROM sales_returns'
            .' WHERE sales_returns.business_id = sales_invoices.business_id'
            .' AND sales_returns.sales_invoice_id = sales_invoices.id'
            ." AND sales_returns.status = '".SalesReturn::STATUS_POSTED."'), 0)"
            .' - COALESCE((SELECT SUM(sales_returns.applied_amount) FROM sales_returns'
            .' WHERE sales_returns.business_id = sales_invoices.business_id'
            .' AND sales_returns.sales_invoice_id = sales_invoices.id'
            ." AND sales_returns.status = '".SalesReturn::STATUS_POSTED."'), 0)"
            .' + COALESCE((SELECT SUM(sales_returns.applied_amount) FROM sales_returns'
            .' WHERE sales_returns.applied_to_invoice_id = sales_invoices.id'
            ." AND sales_returns.status = '".SalesReturn::STATUS_POSTED."'), 0)))"
            .', 4) * sales_invoices.exchange_rate), 0) as total';

        $query = DB::table('sales_invoices')
            ->where('sales_invoices.business_id', $business->getKey())
            ->where('sales_invoices.status', $posted);

        if ($branchId !== null) {
            $query->where('sales_invoices.branch_id', $branchId);
        }

        return BigDecimal::of((string) $query->selectRaw($sql)->value('total'))->toScale(4, RoundingMode::HalfUp);
    }

    /**
     * Payables, the same way: every posted purchase invoice as one
     * SUM, mirroring PurchaseInvoice::outstandingAmount() (total less
     * payments and cheques, less posted returns, less supplier
     * credits).
     */
    private function outstandingPurchaseTotal(Business $business, ?int $branchId): BigDecimal
    {
        $active = 'active';

        $sql = 'COALESCE(SUM(ROUND(('
            .'purchase_invoices.total_amount'
            ." - COALESCE((SELECT SUM(payment_allocations.allocated_amount) FROM payment_allocations"
            ." WHERE payment_allocations.allocatable_type = 'purchase_invoice'"
            .' AND payment_allocations.allocatable_id = CAST(purchase_invoices.id AS CHAR)'
            ." AND payment_allocations.status = '{$active}'), 0)"
            .' - COALESCE((SELECT SUM(cheque_allocations.allocated_amount) FROM cheque_allocations'
            .' INNER JOIN cheques ON cheques.id = cheque_allocations.cheque_id'
            ." WHERE cheque_allocations.allocatable_type = 'purchase_invoice'"
            .' AND cheque_allocations.allocatable_id = CAST(purchase_invoices.id AS CHAR)'
            ." AND cheque_allocations.status = '{$active}'"
            ." AND (cheques.direction = '".Cheque::DIRECTION_ISSUED."' OR cheques.status = '".Cheque::STATUS_ENDORSED."')), 0)"
            .' - COALESCE((SELECT SUM(purchase_return_lines.line_total) FROM purchase_return_lines'
            .' INNER JOIN purchase_returns ON purchase_returns.id = purchase_return_lines.purchase_return_id'
            .' WHERE purchase_returns.purchase_invoice_id = purchase_invoices.id'
            ." AND purchase_returns.status = 'posted'), 0)"
            .' - COALESCE((SELECT SUM(supplier_credits.amount) FROM supplier_credits'
            .' WHERE supplier_credits.purchase_invoice_id = purchase_invoices.id), 0))'
            .', 4) * purchase_invoices.exchange_rate), 0) as total';

        $query = DB::table('purchase_invoices')
            ->where('purchase_invoices.business_id', $business->getKey())
            ->where('purchase_invoices.status', PurchaseInvoice::STATUS_POSTED);

        if ($branchId !== null) {
            $query->where('purchase_invoices.branch_id', $branchId);
        }

        return BigDecimal::of((string) $query->selectRaw($sql)->value('total'))->toScale(4, RoundingMode::HalfUp);
    }

    /**
     * Posted returns in the period. A return is posted at creation,
     * so its day is the Cairo date of created_at.
     *
     * @return Collection<int, SalesReturn>
     */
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

    /**
     * Non-cancelled expenses incurred in the period (the F9.3
     * accrual: the expense IS the accrual, paid later via movements).
     *
     * @return Collection<int, Expense>
     */
    private function periodExpenses(Business $business, string $from, string $to, ?int $branchId): Collection
    {
        $query = Expense::query()
            ->where('business_id', $business->getKey())
            ->where('status', '!=', Expense::STATUS_CANCELLED)
            ->whereDate('incurred_at', '>=', $from)
            ->whereDate('incurred_at', '<=', $to);

        if ($branchId !== null) {
            $query->where('branch_id', $branchId);
        }

        return $query->orderBy('id')->get();
    }

    /**
     * The account ids the viewer may view (cash_account.view,
     * branch + cash-account scope — the F9.1 rule). Every
     * movement-based section is scoped to these ids, so the
     * collections, flows and balances sections can never disagree
     * about which accounts count, and a scoped member never sees
     * another account's money.
     *
     * @return list<int>
     */
    private function visibleAccountIds(Business $business, User $viewer): array
    {
        return CashAccount::query()
            ->where('business_id', $business->getKey())
            ->orderBy('id')
            ->get(['id', 'branch_id'])
            ->filter(fn (CashAccount $account) => $this->permissions->userCan(
                $viewer, $business, 'cash_account.view', branchId: $account->branch_id, cashAccountId: $account->getKey()
            ))
            ->map(fn (CashAccount $account) => (int) $account->getKey())
            ->values()
            ->all();
    }

    /**
     * The period's movements (posted or reversed — the balanceFor
     * rule) on the viewer's visible accounts only.
     *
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

    /**
     * @param  Collection<int, mixed>  $rows
     */
    private function sumAmounts(Collection $rows, string $column): BigDecimal
    {
        $total = BigDecimal::zero();

        foreach ($rows as $row) {
            $total = $total->plus(BigDecimal::of((string) $row->{$column}));
        }

        return $total->toScale(4, RoundingMode::HalfUp);
    }

    /**
     * @param  Collection<int, mixed>  $rows
     */
    private function sumConverted(Collection $rows, string $amountColumn, string $rateColumn): BigDecimal
    {
        $total = BigDecimal::zero();

        foreach ($rows as $row) {
            $amount = BigDecimal::of((string) $row->{$amountColumn});
            $rate = BigDecimal::of((string) ($row->{$rateColumn} ?? '1'));
            $total = $total->plus($amount->multipliedBy($rate));
        }

        return $total->toScale(4, RoundingMode::HalfUp);
    }

    /**
     * @param  Collection<int, CashAccountMovement>  $movements
     * @param  string|list<string>  $types
     */
    private function sumMovements(Collection $movements, string|array $types): BigDecimal
    {
        $types = (array) $types;
        $total = BigDecimal::zero();

        foreach ($movements as $movement) {
            if (in_array($movement->movement_type, $types, true)) {
                $total = $total->plus(BigDecimal::of((string) $movement->signed_amount));
            }
        }

        return $total->toScale(4, RoundingMode::HalfUp);
    }

    /**
     * Collections split by payment method, from the movements'
     * own payment_method_id (the movement ledger is the source —
     * E10.1). A movement with no method lands on "unknown".
     *
     * @param  Collection<int, CashAccountMovement>  $movements
     * @return list<array{code: string, name_ar: string, name_en: string|null, total: string}>
     */
    private function collectionsByMethod(Business $business, Collection $movements): array
    {
        /** @var array<int, BigDecimal> $totals */
        $totals = [];

        foreach ($movements as $movement) {
            if (! in_array($movement->movement_type, ['customer_collection', 'customer_advance'], true)) {
                continue;
            }

            $methodId = (int) $movement->payment_method_id;
            $totals[$methodId] ??= BigDecimal::zero();
            $totals[$methodId] = $totals[$methodId]->plus(BigDecimal::of((string) $movement->signed_amount));
        }

        $methods = PaymentMethod::query()
            ->where('business_id', $business->getKey())
            ->whereIn('id', array_keys($totals))
            ->get(['id', 'code', 'name_ar', 'name_en'])
            ->keyBy('id');

        $rows = [];

        foreach ($totals as $methodId => $total) {
            /** @var PaymentMethod|null $method */
            $method = $methods->get($methodId);
            $rows[] = [
                'code' => $method !== null ? (string) $method->code : 'unknown',
                'name_ar' => $method !== null ? (string) $method->name_ar : 'غير معروف',
                'name_en' => $method !== null ? (string) $method->name_en : 'Unknown',
                'total' => $this->str($total->toScale(4, RoundingMode::HalfUp)),
            ];
        }

        usort($rows, fn (array $a, array $b): int => $b['total'] <=> $a['total']);

        return $rows;
    }

    /**
     * @param  Collection<int, SalesInvoice>  $invoices
     * @return array{net_revenue: string, cost: string, profit: string, margin_percent: string|null}
     */
    private function grossProfit(Business $business, Collection $invoices): array
    {
        $perInvoice = $this->profits->forInvoices($business, $invoices);

        $netRevenue = BigDecimal::zero();
        $cost = BigDecimal::zero();
        $profit = BigDecimal::zero();

        foreach ($perInvoice as $computed) {
            if ($computed === null) {
                continue;
            }

            $netRevenue = $netRevenue->plus(BigDecimal::of($computed['net_revenue']));
            $cost = $cost->plus(BigDecimal::of($computed['cost']));
            $profit = $profit->plus(BigDecimal::of($computed['profit']));
        }

        return [
            'net_revenue' => $this->str($netRevenue->toScale(4, RoundingMode::HalfUp)),
            'cost' => $this->str($cost->toScale(4, RoundingMode::HalfUp)),
            'profit' => $this->str($profit->toScale(4, RoundingMode::HalfUp)),
            'margin_percent' => $netRevenue->isZero()
                ? null
                : (string) $profit->dividedBy($netRevenue, 2, RoundingMode::HalfUp)->multipliedBy('100')->toScale(2, RoundingMode::HalfUp),
        ];
    }

    /**
     * One row per account the viewer may view (cash_account.view,
     * branch + cash-account scope). The balance is shown only when
     * the viewer holds cash_account.view_balances for THAT account;
     * otherwise it is null — never a leaked figure, never a zero.
     *
     * @param  list<int>  $visibleIds
     * @return array{rows: list<array{id: int, name_ar: string, name_en: string, type: string, currency: string, branch_id: int|null, balance: string|null}>, combined_total: string|null, combined_currency: string|null}
     */
    private function accountBalances(Business $business, User $viewer, array $visibleIds): array
    {
        /** @var list<CashAccount> $accounts */
        $accounts = CashAccount::query()
            ->where('business_id', $business->getKey())
            ->whereIn('id', $visibleIds)
            ->orderBy('id')
            ->get()
            ->all();

        $rows = [];
        $currencies = [];
        $combined = BigDecimal::zero();
        $allVisible = true;

        foreach ($accounts as $account) {
            $canBalance = $this->permissions->userCan(
                $viewer, $business, 'cash_account.view_balances', branchId: $account->branch_id, cashAccountId: $account->getKey()
            );

            $balance = $canBalance ? CashAccountMovement::balanceFor($account) : null;

            if ($balance === null) {
                $allVisible = false;
            } else {
                $combined = $combined->plus(BigDecimal::of($balance));
            }

            $currencies[(string) $account->currency] = true;

            $rows[] = [
                'id' => (int) $account->getKey(),
                'name_ar' => (string) $account->name_ar,
                'name_en' => (string) $account->name_en,
                'type' => (string) $account->type,
                'currency' => (string) $account->currency,
                'branch_id' => $account->branch_id !== null ? (int) $account->branch_id : null,
                'balance' => $balance,
            ];
        }

        // One combined total only when every visible account shares
        // one currency AND every balance is visible (the F9.1 rule).
        // (No rows implies no currencies, so singleCurrency is
        // already false then — no separate empty check is needed.)
        $singleCurrency = count($currencies) === 1;

        return [
            'rows' => $rows,
            'combined_total' => $singleCurrency && $allVisible
                ? $this->str($combined->toScale(4, RoundingMode::HalfUp))
                : null,
            'combined_currency' => $singleCurrency && $allVisible
                ? (string) array_key_first($currencies)
                : null,
        ];
    }

    /**
     * Inflows/outflows/net per visible account (the movement ledger
     * in the period, same scoping as the balances section).
     *
     * @param  Collection<int, CashAccountMovement>  $movements
     * @param  list<int>  $visibleIds
     * @return list<array{account_id: int, name_ar: string, currency: string, inflows: string, outflows: string, net: string}>
     */
    private function flowsByAccount(Business $business, Collection $movements, array $visibleIds): array
    {
        /** @var list<CashAccount> $accounts */
        $accounts = CashAccount::query()
            ->where('business_id', $business->getKey())
            ->whereIn('id', $visibleIds)
            ->orderBy('id')
            ->get()
            ->all();

        $byAccount = [];

        foreach ($accounts as $account) {
            $byAccount[(int) $account->getKey()] = [
                'account_id' => (int) $account->getKey(),
                'name_ar' => (string) $account->name_ar,
                'currency' => (string) $account->currency,
                'inflows' => BigDecimal::zero(),
                'outflows' => BigDecimal::zero(),
            ];
        }

        foreach ($movements as $movement) {
            $accountId = (int) $movement->cash_account_id;

            if (! isset($byAccount[$accountId])) {
                continue;
            }

            $signed = BigDecimal::of((string) $movement->signed_amount);

            if ($signed->isPositive()) {
                $byAccount[$accountId]['inflows'] = $byAccount[$accountId]['inflows']->plus($signed);
            } elseif ($signed->isNegative()) {
                $byAccount[$accountId]['outflows'] = $byAccount[$accountId]['outflows']->plus($signed->negated());
            }
        }

        $rows = [];

        foreach ($byAccount as $row) {
            $rows[] = [
                'account_id' => $row['account_id'],
                'name_ar' => $row['name_ar'],
                'currency' => $row['currency'],
                'inflows' => $this->str($row['inflows']->toScale(4, RoundingMode::HalfUp)),
                'outflows' => $this->str($row['outflows']->toScale(4, RoundingMode::HalfUp)),
                'net' => $this->str($row['inflows']->minus($row['outflows'])->toScale(4, RoundingMode::HalfUp)),
            ];
        }

        return $rows;
    }

    /**
     * Transfers are non-revenue / non-expense: their own lines,
     * never folded into sales or expenses.
     *
     * @param  Collection<int, CashAccountMovement>  $movements
     * @return array{in: string, out: string}
     */
    private function transferTotals(Collection $movements): array
    {
        return [
            'in' => $this->str($this->sumMovements($movements, 'internal_transfer_in')),
            'out' => $this->str($this->sumMovements($movements, 'internal_transfer_out')->negated()),
        ];
    }

    /**
     * Unapplied customer credits: POSTED receipt payments from
     * customers whose allocated total is below the payment total.
     * A reversed payment owes nothing — its allocations are
     * reversed with it, so it is excluded outright.
     *
     * @return array{total: string, count: int}
     */
    private function unappliedCredits(Business $business, ?int $branchId): array
    {
        $query = Payment::query()
            ->where('business_id', $business->getKey())
            ->where('payment_type', Payment::TYPE_RECEIPT)
            ->where('party_type', 'customer')
            ->where('status', Payment::STATUS_POSTED);

        if ($branchId !== null) {
            $query->where('branch_id', $branchId);
        }

        $total = BigDecimal::zero();
        $count = 0;

        /** @var list<Payment> $payments */
        $payments = $query->orderBy('id')->get()->all();

        foreach ($payments as $payment) {
            $unapplied = BigDecimal::of($payment->unappliedAmount());

            if ($unapplied->isPositive()) {
                $rate = BigDecimal::of((string) ($payment->exchange_rate ?? '1'));
                $total = $total->plus($unapplied->multipliedBy($rate));
                $count++;
            }
        }

        return [
            'total' => $this->str($total->toScale(4, RoundingMode::HalfUp)),
            'count' => $count,
        ];
    }

    /**
     * Net sales per Cairo day in the period (invoices minus
     * returns that day). Days with no activity carry 0.0000 so
     * the trend never has a gap.
     *
     * @return list<array{date: string, net_sales: string, invoice_count: int}>
     */
    private function salesTrend(Business $business, string $from, string $to, ?int $branchId): array
    {
        $tz = $business->timezone ?: 'Africa/Cairo';
        $days = [];
        $cursor = CarbonImmutable::parse($from, $tz)->startOfDay();
        $last = CarbonImmutable::parse($to, $tz)->startOfDay();

        while ($cursor->lessThanOrEqualTo($last)) {
            $days[$cursor->toDateString()] = ['date' => $cursor->toDateString(), 'net_sales' => BigDecimal::zero(), 'invoice_count' => 0];
            $cursor = $cursor->addDay();
        }

        [$start, $end] = $this->rangeBounds($business, $from, $to);

        /** @var list<SalesInvoice> $invoices */
        $invoices = SalesInvoice::query()
            ->where('business_id', $business->getKey())
            ->where('status', SalesInvoice::STATUS_POSTED)
            ->where('posted_at', '>=', $start)
            ->where('posted_at', '<', $end)
            ->when($branchId !== null, fn ($query) => $query->where('branch_id', $branchId))
            ->get(['id', 'total_amount', 'exchange_rate', 'posted_at'])
            ->all();

        foreach ($invoices as $invoice) {
            $day = $invoice->posted_at->copy()->setTimezone($tz)->toDateString();

            if (! isset($days[$day])) {
                continue;
            }

            $amount = BigDecimal::of((string) $invoice->total_amount)
                ->multipliedBy(BigDecimal::of((string) ($invoice->exchange_rate ?? '1')));
            $days[$day]['net_sales'] = $days[$day]['net_sales']->plus($amount);
            $days[$day]['invoice_count']++;
        }

        /** @var list<SalesReturn> $returns */
        $returns = SalesReturn::query()
            ->where('business_id', $business->getKey())
            ->where('status', SalesReturn::STATUS_POSTED)
            ->where('created_at', '>=', $start)
            ->where('created_at', '<', $end)
            ->when($branchId !== null, fn ($query) => $query->where('branch_id', $branchId))
            ->get(['id', 'total_amount', 'created_at'])
            ->all();

        foreach ($returns as $return) {
            $day = $return->created_at->copy()->setTimezone($tz)->toDateString();

            if (! isset($days[$day])) {
                continue;
            }

            $days[$day]['net_sales'] = $days[$day]['net_sales']->minus(BigDecimal::of((string) $return->total_amount));
        }

        return array_values(array_map(fn (array $day): array => [
            'date' => $day['date'],
            'net_sales' => $this->str($day['net_sales']->toScale(4, RoundingMode::HalfUp)),
            'invoice_count' => $day['invoice_count'],
        ], $days));
    }

    /**
     * Top 5 products by net revenue (line_total − tax_amount) on
     * the period's posted invoices.
     *
     * @param  Collection<int, SalesInvoice>  $invoices
     * @return list<array{product_id: int, name_ar: string, quantity: string, revenue: string}>
     */
    private function topProducts(Business $business, Collection $invoices): array
    {
        $lines = $this->periodInvoiceLines($invoices);

        /** @var array<int, array{revenue: BigDecimal, quantity: BigDecimal}> $byProduct */
        $byProduct = [];

        foreach ($lines as $line) {
            $productId = (int) $line->product_id;
            $net = BigDecimal::of((string) $line->line_total)->minus(BigDecimal::of((string) $line->tax_amount));
            $byProduct[$productId] ??= ['revenue' => BigDecimal::zero(), 'quantity' => BigDecimal::zero()];
            $byProduct[$productId]['revenue'] = $byProduct[$productId]['revenue']->plus($net);
            $byProduct[$productId]['quantity'] = $byProduct[$productId]['quantity']->plus(BigDecimal::of((string) $line->base_quantity));
        }

        $products = Product::query()
            ->where('business_id', $business->getKey())
            ->whereIn('id', array_keys($byProduct))
            ->get(['id', 'name_ar'])
            ->keyBy('id');

        $rows = [];

        foreach ($byProduct as $productId => $totals) {
            /** @var Product|null $product */
            $product = $products->get($productId);
            $rows[] = [
                'product_id' => $productId,
                'name_ar' => $product !== null ? (string) $product->name_ar : '—',
                // Quantities are 3dp (money is 4dp — str() would
                // re-scale the quantity to 4dp).
                'quantity' => $totals['quantity']->toScale(3, RoundingMode::HalfUp)->__toString(),
                'revenue' => $this->str($totals['revenue']->toScale(4, RoundingMode::HalfUp)),
            ];
        }

        usort($rows, fn (array $a, array $b): int => $b['revenue'] <=> $a['revenue']);

        return array_slice($rows, 0, 5);
    }

    /**
     * Net revenue (line_total − tax_amount) per product category on
     * the period's posted invoices. Σ mix == Σ (invoice
     * total_amount − tax_amount) over the same invoices.
     *
     * @param  Collection<int, SalesInvoice>  $invoices
     * @return list<array{category_id: int|null, name_ar: string, revenue: string}>
     */
    private function categoryMix(Business $business, Collection $invoices): array
    {
        $lines = $this->periodInvoiceLines($invoices);

        $productIds = $lines->map(fn ($line): int => (int) $line->product_id)->unique()->values()->all();

        $categoryByProduct = Product::query()
            ->where('business_id', $business->getKey())
            ->whereIn('id', $productIds)
            ->pluck('category_id', 'id');

        /** @var array<int|string, BigDecimal> $byCategory */
        $byCategory = [];

        foreach ($lines as $line) {
            $categoryId = $categoryByProduct->get((int) $line->product_id);
            $key = $categoryId === null ? 'uncategorized' : (int) $categoryId;
            $net = BigDecimal::of((string) $line->line_total)->minus(BigDecimal::of((string) $line->tax_amount));
            $byCategory[$key] ??= BigDecimal::zero();
            $byCategory[$key] = $byCategory[$key]->plus($net);
        }

        $categories = Category::query()
            ->where('business_id', $business->getKey())
            ->whereIn('id', array_values(array_filter(array_keys($byCategory), fn ($key): bool => is_int($key))))
            ->get(['id', 'name_ar'])
            ->keyBy('id');

        $rows = [];

        foreach ($byCategory as $key => $total) {
            /** @var Category|null $category */
            $category = is_int($key) ? $categories->get($key) : null;
            $rows[] = [
                'category_id' => is_int($key) ? $key : null,
                'name_ar' => $category !== null ? (string) $category->name_ar : 'بدون تصنيف',
                'revenue' => $this->str($total->toScale(4, RoundingMode::HalfUp)),
            ];
        }

        usort($rows, fn (array $a, array $b): int => $b['revenue'] <=> $a['revenue']);

        return $rows;
    }

    /**
     * @param  Collection<int, SalesInvoice>  $invoices
     * @return Collection<int, SalesInvoiceLine>
     */
    private function periodInvoiceLines(Collection $invoices): Collection
    {
        $ids = $invoices->map(fn (SalesInvoice $invoice): int => (int) $invoice->getKey())->all();

        if ($ids === []) {
            return collect();
        }

        return SalesInvoiceLine::query()
            ->whereIn('sales_invoice_id', $ids)
            ->get(['id', 'sales_invoice_id', 'product_id', 'base_quantity', 'line_total', 'tax_amount']);
    }

    /**
     * Per branch: net sales, collections, expenses. A branch with
     * no activity carries zeros — the comparison never hides a
     * branch.
     *
     * @param  list<int>  $visibleIds
     * @return list<array{branch_id: int, name_ar: string, net_sales: string, collections: string, expenses: string}>
     */
    private function branchComparison(Business $business, string $from, string $to, CarbonImmutable $start, CarbonImmutable $end, array $visibleIds): array
    {
        /** @var list<Branch> $branches */
        $branches = Branch::query()
            ->where('business_id', $business->getKey())
            ->orderBy('id')
            ->get()
            ->all();

        $rows = [];

        foreach ($branches as $branch) {
            $branchId = (int) $branch->getKey();

            $sales = $this->sumConverted(
                $this->postedInvoices($business, $start, $end, $branchId),
                'total_amount',
                'exchange_rate'
            )->minus($this->sumAmounts(
                $this->postedReturns($business, $start, $end, $branchId),
                'total_amount'
            ));

            $collections = $this->sumMovements(
                $this->periodMovements($business, $start, $end, $branchId, $visibleIds),
                ['customer_collection', 'customer_advance']
            );

            $expenses = $this->sumAmounts(
                $this->periodExpenses($business, $from, $to, $branchId),
                'total_amount'
            );

            $rows[] = [
                'branch_id' => $branchId,
                'name_ar' => (string) $branch->name_ar,
                'net_sales' => $this->str($sales->toScale(4, RoundingMode::HalfUp)),
                'collections' => $this->str($collections->toScale(4, RoundingMode::HalfUp)),
                'expenses' => $this->str($expenses->toScale(4, RoundingMode::HalfUp)),
            ];
        }

        return $rows;
    }

    /**
     * Stock alerts: the F7.8 live computation, top 5 by suggested
     * quantity. Business-wide — the suggestion rows carry no
     * branch, so a branch filter does not narrow them.
     *
     * @return array{count: int, rows: list<array{product_id: int, product_name: string, sku: string, on_hand: string, minimum_stock: string, suggested_quantity: string, reasons: list<string>}>}
     */
    private function stockAlerts(Business $business): array
    {
        $suggestions = $this->suggested->suggestions($business);

        $rows = array_slice(array_map(fn (array $row): array => [
            'product_id' => (int) $row['product_id'],
            'product_name' => (string) $row['product_name'],
            'sku' => (string) $row['sku'],
            'on_hand' => (string) $row['on_hand'],
            'minimum_stock' => (string) $row['minimum_stock'],
            'suggested_quantity' => (string) $row['suggested_quantity'],
            'reasons' => array_map('strval', $row['reasons']),
        ], $suggestions), 0, 5);

        return ['count' => count($suggestions), 'rows' => $rows];
    }

    /**
     * Received cheques due within today + 7 days (overdue ones
     * included, flagged). Only in_hand / deposited count — a
     * collected, bounced, returned, endorsed or cancelled cheque
     * is no longer due.
     *
     * @return array{count: int, total: string, overdue_count: int, overdue_total: string}
     */
    private function dueCheques(Business $business, ?int $branchId, string $today): array
    {
        $dueThrough = CarbonImmutable::parse($today, $business->timezone ?: 'Africa/Cairo')->addDays(7)->toDateString();

        $query = Cheque::query()
            ->where('business_id', $business->getKey())
            ->where('direction', Cheque::DIRECTION_RECEIVED)
            ->whereIn('status', [Cheque::STATUS_IN_HAND, Cheque::STATUS_DEPOSITED])
            ->whereDate('due_date', '<=', $dueThrough);

        if ($branchId !== null) {
            $query->where('branch_id', $branchId);
        }

        /** @var list<Cheque> $cheques */
        $cheques = $query->orderBy('due_date')->get()->all();

        $total = BigDecimal::zero();
        $overdueTotal = BigDecimal::zero();
        $overdueCount = 0;

        foreach ($cheques as $cheque) {
            $amount = BigDecimal::of((string) $cheque->amount);
            $total = $total->plus($amount);

            if ($cheque->due_date->toDateString() < $today) {
                $overdueTotal = $overdueTotal->plus($amount);
                $overdueCount++;
            }
        }

        return [
            'count' => count($cheques),
            'total' => $this->str($total->toScale(4, RoundingMode::HalfUp)),
            'overdue_count' => $overdueCount,
            'overdue_total' => $this->str($overdueTotal->toScale(4, RoundingMode::HalfUp)),
        ];
    }

    /**
     * Reconciliation variances in the period: locked cash sessions
     * with a non-zero variance, and locked day-closes with a
     * non-zero stored variance or drift. Each row links to its
     * source — a variance is explained where it lives, never
     * adjusted from here.
     *
     * @return list<array{kind: string, label: string, variance: string, has_drift: bool, url: string}>
     */
    private function variances(Business $business, string $from, string $to, ?int $branchId): array
    {
        $base = (int) $business->getKey();
        $rows = [];

        // closed_at is a UTC timestamp: filter by the Cairo-day
        // UTC range, never whereDate (which takes the UTC day —
        // a session closed at 00:30 Cairo on the 4th is 22:30 UTC
        // on the 3rd and would land on the wrong day; F10.3,
        // E10.3). Day-closes below stay on their date column.
        [$sessionStart, $sessionEnd] = $this->rangeBounds($business, $from, $to);

        $sessionQuery = CashSession::query()
            ->where('business_id', $base)
            ->where('status', CashSession::STATUS_LOCKED)
            ->whereNotNull('variance')
            ->where('variance', '!=', '0')
            ->where('closed_at', '>=', $sessionStart)
            ->where('closed_at', '<', $sessionEnd);

        if ($branchId !== null) {
            $sessionQuery->where('branch_id', $branchId);
        }

        /** @var list<CashSession> $sessions */
        $sessions = $sessionQuery->orderBy('closed_at')->get()->all();

        foreach ($sessions as $session) {
            $rows[] = [
                'kind' => 'cash_session',
                'label' => 'جلسة صندوق '.(string) $session->session_number,
                'variance' => (string) BigDecimal::of((string) $session->variance)->toScale(4, RoundingMode::HalfUp),
                'has_drift' => false,
                'url' => '/businesses/'.$base.'/cash-accounts/'.(int) $session->cash_account_id.'/sessions/'.(int) $session->getKey(),
            ];
        }

        /** @var list<DayClose> $closes */
        $closes = DayClose::query()
            ->where('business_id', $base)
            ->where('status', DayClose::STATUS_LOCKED)
            ->whereDate('date', '>=', $from)
            ->whereDate('date', '<=', $to)
            ->orderBy('date')
            ->get()
            ->all();

        foreach ($closes as $close) {
            $stored = BigDecimal::zero();
            $hasStored = false;

            foreach ($close->lines()->get() as $line) {
                if ($line->variance === null) {
                    continue;
                }

                $variance = BigDecimal::of((string) $line->variance);

                if (! $variance->isZero()) {
                    $stored = $stored->plus($variance);
                    $hasStored = true;
                }
            }

            $drift = $this->dayCloses->recomputeDrift($close);
            $hasDrift = collect($drift)->contains(fn (array $row): bool => $row['drift'] !== '0.0000');

            if (! $hasStored && ! $hasDrift) {
                continue;
            }

            $rows[] = [
                'kind' => 'day_close',
                'label' => 'قفل يوم '.(DisplayDate::date($close->date) ?? $close->dateString()),
                'variance' => $this->str($stored->toScale(4, RoundingMode::HalfUp)),
                'has_drift' => $hasDrift,
                'url' => '/businesses/'.$base.'/day-closes/'.(int) $close->getKey(),
            ];
        }

        return $rows;
    }

    /**
     * @return array<string, string>
     */
    private function drillDownUrls(int $businessId, string $from, string $to, ?int $branchId): array
    {
        $branch = $branchId !== null ? '&branch_id='.$branchId : '';
        $range = 'date_from='.$from.'&date_to='.$to;

        return [
            // Posted-date range: the tile is accrual by posted_at
            // (E10.4), so the detail rows are the invoices posted
            // in the range — their totals minus the refunds tile
            // equal the net sales.
            'sales' => '/businesses/'.$businessId.'/sales/invoices?status=posted&posted_from='.$from.'&posted_to='.$to.$branch,
            // Both receipt types: the tile total is the cash
            // received, allocated or not (D3), so the detail rows
            // must sum to it (E10.4).
            'collections' => '/businesses/'.$businessId.'/cash/search?movement_type=customer_collection,customer_advance&'.$range.$branch,
            'receivables' => '/businesses/'.$businessId.'/collections',
            'payables' => '/businesses/'.$businessId.'/purchasing/invoices?status=posted'.$branch,
            'expenses' => '/businesses/'.$businessId.'/expenses?'.$range.$branch,
            'cheques' => '/businesses/'.$businessId.'/cheques?status=in_hand'.$branch,
            'stock' => '/businesses/'.$businessId.'/purchasing/suggested',
            'accounts' => '/businesses/'.$businessId.'/cash-accounts',
        ];
    }

    private function str(BigDecimal $value): string
    {
        return $value->toScale(4, RoundingMode::HalfUp)->__toString();
    }

    /**
     * How many sales invoices of each status were raised inside the
     * period, drafts and cancellations included, because the status
     * chart is about the documents rather than posted revenue. One
     * grouped query for the whole period, never one per invoice.
     *
     * @return array{draft: int, posted: int, cancelled: int}
     */
    private function invoiceStatusCounts(Business $business, CarbonImmutable $start, CarbonImmutable $end, ?int $branchId): array
    {
        $counts = DB::table('sales_invoices')
            ->where('business_id', $business->getKey())
            ->where('created_at', '>=', $start)
            ->where('created_at', '<', $end)
            ->when($branchId !== null, fn ($query) => $query->where('branch_id', $branchId))
            ->groupBy('status')
            ->selectRaw('status, COUNT(*) as total')
            ->pluck('total', 'status');

        return [
            'draft' => (int) ($counts[SalesInvoice::STATUS_DRAFT] ?? 0),
            'posted' => (int) ($counts[SalesInvoice::STATUS_POSTED] ?? 0),
            'cancelled' => (int) ($counts[SalesInvoice::STATUS_CANCELLED] ?? 0),
        ];
    }
}
