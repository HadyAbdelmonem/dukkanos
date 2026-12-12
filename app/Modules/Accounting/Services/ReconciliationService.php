<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Services;

use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Models\JournalEntryLine;
use App\Modules\Accounting\Support\AccountMappingResolver;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\CashAccountMovement;
use App\Modules\Business\Models\Cheque;
use App\Modules\Business\Models\ChequeAllocation;
use App\Modules\Business\Models\EmployeeAdvance;
use App\Modules\Business\Models\EmployeeAdvanceRepayment;
use App\Modules\Business\Models\EmployeeCustody;
use App\Modules\Business\Models\EmployeeCustodySettlement;
use App\Modules\Business\Models\Expense;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Parties\Models\Customer;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentAllocation;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Purchasing\Models\PurchaseReturn;
use App\Modules\Purchasing\Models\SupplierCredit;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesReturn;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

/**
 * System-wide & cash-account reconciliation center (F11.3,
 * E11.3–E11.5). Read-only: every figure is computed live from
 * posted journals and the sub-ledger documents — nothing here
 * writes a balance, and a discrepancy is fixed only through the
 * existing reversal/adjustment documents.
 *
 * The as-of bound is one Cairo day: GL lines and timestamped
 * documents use `created_at < $asOfEnd` (end = the next local
 * midnight in UTC, the F10.3 DayCloseService rule), date
 * columns use `<= $asOfDate`. Inventory and cheques are
 * current-only — stock balances are a live table and cheque
 * status has no dated history to replay — and their rows say
 * so instead of showing a silently wrong historical figure.
 */
final class ReconciliationService
{
    public function __construct(
        private readonly PermissionService $permissions,
    ) {}

    /**
     * @return array{as_of: string, branch_id: int|null, rows: list<array{key: string, label: string, sub_ledger: string|null, gl: string|null, variance: string|null, status: string, url: string, current_only: bool, restricted: bool, details: list<array{id: int, name: string, balance: string|null, restricted: bool}>}>, total_variance: string}
     */
    public function reconcile(Business $business, string $asOfDate, CarbonImmutable $asOfEnd, ?int $branchId, User $viewer): array
    {
        $sums = $this->glSums($business, $asOfEnd, $branchId);
        $rows = [];

        $rows[] = $this->row(
            $business, 'receivables', 'receivables',
            $this->receivablesSubledger($business, $asOfEnd, $branchId),
            $sums, route('businesses.sales.invoices.index', $business),
        );
        $rows[] = $this->row(
            $business, 'payables', 'payables',
            $this->payablesSubledger($business, $asOfEnd, $branchId),
            $sums, route('businesses.purchasing.invoices.index', $business),
        );
        $rows[] = $this->currentOnlyRow(
            $business, 'inventory', 'inventory',
            $this->inventorySubledger($business, $branchId),
            $sums, route('businesses.warehouses.index', $business),
        );
        $rows[] = $this->row(
            $business, 'customer_advances', 'customer_advances',
            $this->advancesSubledger($business, $asOfEnd, $branchId, 'customer'),
            $sums, route('businesses.payments.index', $business),
        );
        $rows[] = $this->row(
            $business, 'supplier_advances', 'supplier_advances',
            $this->advancesSubledger($business, $asOfEnd, $branchId, 'supplier'),
            $sums, route('businesses.payments.index', $business),
        );
        $rows[] = $this->currentOnlyRow(
            $business, 'cheques_received', 'cheques_under_collection',
            $this->chequesSubledger($business, Cheque::DIRECTION_RECEIVED),
            $sums, route('businesses.cheques.index', $business),
        );
        $rows[] = $this->currentOnlyRow(
            $business, 'cheques_issued', 'cheques_payable',
            $this->chequesSubledger($business, Cheque::DIRECTION_ISSUED),
            $sums, route('businesses.cheques.index', $business),
        );

        foreach ($this->cashGroups($business, $asOfEnd, $branchId, $viewer) as $group) {
            $rows[] = $group;
        }

        $rows[] = $this->custodyRow($business, $asOfDate, $asOfEnd, $branchId, $viewer, $sums);
        $rows[] = $this->employeeAdvancesRow($business, $asOfDate, $branchId, $sums);

        $totalVariance = BigDecimal::zero();
        foreach ($rows as $row) {
            if ($row['variance'] !== null) {
                $totalVariance = $totalVariance->plus(BigDecimal::of($row['variance']));
            }
        }

        return [
            'as_of' => $asOfDate,
            'branch_id' => $branchId,
            'rows' => $rows,
            'total_variance' => $this->str($totalVariance->toScale(4, RoundingMode::HalfUp)),
        ];
    }

    /**
     * Current-state exception checks (E11.4). Each exception
     * links to its source record; none is ever auto-fixed.
     *
     * @return list<array{type: string, severity: string, label: string, amount: string|null, source_type: string, source_id: int, url: string}>
     */
    public function exceptions(Business $business, ?int $branchId): array
    {
        $out = [];
        $out = [...$out, ...$this->missingPostingExceptions($business, $branchId)];
        $out = [...$out, ...$this->duplicatePostingExceptions($business, $branchId)];
        $out = [...$out, ...$this->orphanAllocationExceptions($business, $branchId)];
        $out = [...$out, ...$this->allocationExceedsPaymentExceptions($business, $branchId)];
        $out = [...$out, ...$this->reversedPaymentExceptions($business, $branchId)];
        $out = [...$out, ...$this->wrongBranchExceptions($business, $branchId)];

        return $out;
    }

    // -- rows ----------------------------------------------------------

    /**
     * @param  array<int, array{debit: BigDecimal, credit: BigDecimal, account: ChartOfAccount}>  $sums
     * @return array{key: string, label: string, sub_ledger: string|null, gl: string|null, variance: string|null, status: string, url: string, current_only: bool, restricted: bool, details: list<array{id: int, name: string, balance: string|null, restricted: bool}>}
     */
    private function row(Business $business, string $key, string $role, ?BigDecimal $sub, array $sums, string $url): array
    {
        $gl = $this->glBalanceForRole($business, $role, $sums);

        return $this->buildRow($key, $sub, $gl, $url, false, []);
    }

    /**
     * @param  array<int, array{debit: BigDecimal, credit: BigDecimal, account: ChartOfAccount}>  $sums
     * @return array{key: string, label: string, sub_ledger: string|null, gl: string|null, variance: string|null, status: string, url: string, current_only: bool, restricted: bool, details: list<array{id: int, name: string, balance: string|null, restricted: bool}>}
     */
    private function currentOnlyRow(Business $business, string $key, string $role, ?BigDecimal $sub, array $sums, string $url): array
    {
        $gl = $this->glBalanceForRole($business, $role, $sums);

        return $this->buildRow($key, $sub, $gl, $url, true, []);
    }

    /**
     * @param  list<array{id: int, name: string, balance: string|null, restricted: bool}>  $details
     * @return array{key: string, label: string, sub_ledger: string|null, gl: string|null, variance: string|null, status: string, url: string, current_only: bool, restricted: bool, details: list<array{id: int, name: string, balance: string|null, restricted: bool}>}
     */
    private function buildRow(string $key, ?BigDecimal $sub, ?BigDecimal $gl, string $url, bool $currentOnly, array $details): array
    {
        if ($sub === null || $gl === null) {
            return [
                'key' => $key,
                'label' => (string) trans('reconciliation.row_'.$key),
                'sub_ledger' => $sub === null ? null : $this->str($sub),
                'gl' => $gl === null ? null : $this->str($gl),
                'variance' => null,
                'status' => 'unavailable',
                'url' => $url,
                'current_only' => $currentOnly,
                'restricted' => false,
                'details' => $details,
            ];
        }

        $variance = $sub->minus($gl)->toScale(4, RoundingMode::HalfUp);

        return [
            'key' => $key,
            'label' => (string) trans('reconciliation.row_'.$key),
            'sub_ledger' => $this->str($sub),
            'gl' => $this->str($gl),
            'variance' => $this->str($variance),
            'status' => $variance->isZero() ? 'matched' : 'difference',
            'url' => $url,
            'current_only' => $currentOnly,
            'restricted' => false,
            'details' => $details,
        ];
    }

    /**
     * Cash accounts grouped by their mapped GL account (1110 /
     * 1120 / 1130): several accounts share one GL account, so
     * the group ties and each account's ledger is a detail
     * line, gated per account on cash_account.view_balances.
     *
     * @return list<array{key: string, label: string, sub_ledger: string|null, gl: string|null, variance: string|null, status: string, url: string, current_only: bool, restricted: bool, details: list<array{id: int, name: string, balance: string|null, restricted: bool}>}>
     */
    private function cashGroups(Business $business, CarbonImmutable $asOfEnd, ?int $branchId, User $viewer): array
    {
        $typeToCode = [
            CashAccount::TYPE_CASHBOX => '1110',
            CashAccount::TYPE_BANK => '1120',
            CashAccount::TYPE_INSTAPAY => '1130',
            CashAccount::TYPE_VODAFONE_CASH => '1130',
            CashAccount::TYPE_WALLET => '1130',
            CashAccount::TYPE_CARD_CLEARING => '1120',
        ];
        $codeToRoles = [
            '1110' => ['cashbox'],
            '1120' => ['bank_account', 'card_clearing'],
            '1130' => ['instapay', 'vodafone_cash', 'wallet'],
        ];

        /** @var Collection<int, CashAccount> $accounts */
        $accounts = CashAccount::query()
            ->where('business_id', $business->getKey())
            ->whereIn('type', array_keys($typeToCode))
            ->orderBy('id')
            ->get();

        $groups = [];
        foreach ($accounts as $account) {
            $code = $typeToCode[$account->type];
            $groups[$code] ??= ['roles' => $codeToRoles[$code], 'accounts' => []];
            $groups[$code]['accounts'][] = $account;
        }

        $sums = $this->glSums($business, $asOfEnd, $branchId);
        $rows = [];
        foreach ($groups as $code => $group) {
            $details = [];
            $sub = BigDecimal::zero();
            $anyRestricted = false;
            foreach ($group['accounts'] as $account) {
                $canView = $this->permissions->userCan($viewer, $business, 'cash_account.view_balances', cashAccountId: (int) $account->getKey());
                $balance = $this->cashBalanceAsOf($account, $asOfEnd, $branchId);
                $details[] = [
                    'id' => (int) $account->getKey(),
                    'name' => (string) ($account->name_ar ?? $account->name_en),
                    'balance' => $canView ? $this->str($balance) : null,
                    'restricted' => ! $canView,
                ];
                if (! $canView) {
                    $anyRestricted = true;
                }
                $sub = $sub->plus($balance);
            }

            // Several roles can share one account (1120) — the
            // distinct accounts' balances are counted once.
            $gl = $this->glBalanceForRolesDistinct($business, $group['roles'], $sums);

            $row = $this->buildRow('cash_'.$code, $sub->toScale(4, RoundingMode::HalfUp), $gl, route('businesses.cash-accounts.index', $business), false, $details);
            if ($anyRestricted) {
                $row['restricted'] = true;
            }
            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * Custody (1421) is fed by two sources: custody-type cash
     * accounts (their movements post to 1421) and employee
     * custody issues (Dr 1421). The row combines both against
     * the one GL balance.
     *
     * @param  array<int, array{debit: BigDecimal, credit: BigDecimal, account: ChartOfAccount}>  $sums
     * @return array{key: string, label: string, sub_ledger: string|null, gl: string|null, variance: string|null, status: string, url: string, current_only: bool, restricted: bool, details: list<array{id: int, name: string, balance: string|null, restricted: bool}>}
     */
    private function custodyRow(Business $business, string $asOfDate, CarbonImmutable $asOfEnd, ?int $branchId, User $viewer, array $sums): array
    {
        if ($branchId !== null) {
            // Custody and employee advances carry no branch.
            return $this->buildRow('custody_1421', null, null, route('businesses.custody.index', $business), false, []);
        }

        /** @var Collection<int, CashAccount> $accounts */
        $accounts = CashAccount::query()
            ->where('business_id', $business->getKey())
            ->where('type', CashAccount::TYPE_CUSTODY)
            ->orderBy('id')
            ->get();

        $details = [];
        $sub = $this->employeeCustodySubledger($business, $asOfDate, $asOfEnd);
        foreach ($accounts as $account) {
            $canView = $this->permissions->userCan($viewer, $business, 'cash_account.view_balances', cashAccountId: (int) $account->getKey());
            $balance = $this->cashBalanceAsOf($account, $asOfEnd, $branchId);
            $details[] = [
                'id' => (int) $account->getKey(),
                'name' => (string) ($account->name_ar ?? $account->name_en),
                'balance' => $canView ? $this->str($balance) : null,
                'restricted' => ! $canView,
            ];
            $sub = $sub->plus($balance);
        }
        $details[] = [
            'id' => 0,
            'name' => (string) trans('reconciliation.detail_employee_custody'),
            'balance' => $this->str($this->employeeCustodySubledger($business, $asOfDate, $asOfEnd)),
            'restricted' => false,
        ];

        $gl = $this->glBalanceForRole($business, 'custody', $sums);

        return $this->buildRow('custody_1421', $sub->toScale(4, RoundingMode::HalfUp), $gl, route('businesses.custody.index', $business), false, $details);
    }

    /**
     * @param  array<int, array{debit: BigDecimal, credit: BigDecimal, account: ChartOfAccount}>  $sums
     * @return array{key: string, label: string, sub_ledger: string|null, gl: string|null, variance: string|null, status: string, url: string, current_only: bool, restricted: bool, details: list<array{id: int, name: string, balance: string|null, restricted: bool}>}
     */
    private function employeeAdvancesRow(Business $business, string $asOfDate, ?int $branchId, array $sums): array
    {
        if ($branchId !== null) {
            return $this->buildRow('employee_advances', null, null, route('businesses.custody.index', $business), false, []);
        }

        $gl = $this->glBalanceForRole($business, 'employee_receivables', $sums);

        return $this->buildRow('employee_advances', $this->employeeAdvancesSubledger($business, $asOfDate), $gl, route('businesses.custody.index', $business), false, []);
    }

    // -- GL side -------------------------------------------------------

    /**
     * Posted lines before the bound, grouped by GL account,
     * in base currency. Several roles can share one account —
     * callers that sum across roles must de-duplicate by
     * account id (see glBalanceForRolesDistinct).
     *
     * @return array<int, array{debit: BigDecimal, credit: BigDecimal, account: ChartOfAccount}>
     */
    private function glSums(Business $business, CarbonImmutable $asOfEnd, ?int $branchId): array
    {
        /** @var Collection<int, JournalEntryLine> $lines */
        $lines = JournalEntryLine::query()
            ->with(['entry', 'account'])
            ->whereHas('entry', function ($query) use ($business, $asOfEnd, $branchId): void {
                $query->where('business_id', $business->getKey())
                    ->whereIn('status', [JournalEntry::STATUS_POSTED, JournalEntry::STATUS_REVERSED])
                    ->where('created_at', '<', $asOfEnd);
                if ($branchId !== null) {
                    $query->where('branch_id', $branchId);
                }
            })
            ->get(['gl_account_id', 'base_debit', 'base_credit']);

        $sums = [];
        foreach ($lines as $line) {
            $id = (int) $line->gl_account_id;
            $sums[$id] ??= ['debit' => BigDecimal::zero(), 'credit' => BigDecimal::zero(), 'account' => $line->account];
            $sums[$id]['debit'] = $sums[$id]['debit']->plus(BigDecimal::of((string) $line->base_debit));
            $sums[$id]['credit'] = $sums[$id]['credit']->plus(BigDecimal::of((string) $line->base_credit));
        }

        return $sums;
    }

    /**
     * @param  array<int, array{debit: BigDecimal, credit: BigDecimal, account: ChartOfAccount}>  $sums
     */
    private function glBalanceForRole(Business $business, string $role, array $sums): ?BigDecimal
    {
        $account = AccountMappingResolver::accountFor($business, $role);
        if ($account === null) {
            return null;
        }

        return $this->signedBalance($account, $sums);
    }

    /**
     * The balance of the DISTINCT accounts mapped to the
     * given roles (several roles share one account — it is
     * counted once).
     *
     * @param  list<string>  $roles
     * @param  array<int, array{debit: BigDecimal, credit: BigDecimal, account: ChartOfAccount}>  $sums
     */
    private function glBalanceForRolesDistinct(Business $business, array $roles, array $sums): ?BigDecimal
    {
        $accounts = [];
        foreach ($roles as $role) {
            $account = AccountMappingResolver::accountFor($business, $role);
            if ($account === null) {
                continue;
            }
            $accounts[(int) $account->getKey()] = $account;
        }

        if ($accounts === []) {
            return null;
        }

        $total = BigDecimal::zero();
        foreach ($accounts as $account) {
            $total = $total->plus($this->signedBalance($account, $sums));
        }

        return $total->toScale(4, RoundingMode::HalfUp);
    }

    /**
     * @param  array<int, array{debit: BigDecimal, credit: BigDecimal, account: ChartOfAccount}>  $sums
     */
    private function signedBalance(ChartOfAccount $account, array $sums): BigDecimal
    {
        $id = (int) $account->getKey();
        $debit = $sums[$id]['debit'] ?? BigDecimal::zero();
        $credit = $sums[$id]['credit'] ?? BigDecimal::zero();

        return ($account->normal_balance === ChartOfAccount::NORMAL_CREDIT
            ? $credit->minus($debit)
            : $debit->minus($credit))->toScale(4, RoundingMode::HalfUp);
    }

    // -- sub-ledgers ---------------------------------------------------

    private function receivablesSubledger(Business $business, CarbonImmutable $asOfEnd, ?int $branchId): BigDecimal
    {
        /** @var Collection<int, SalesInvoice> $invoices */
        $invoices = SalesInvoice::query()
            ->where('business_id', $business->getKey())
            ->where('status', SalesInvoice::STATUS_POSTED)
            ->where('created_at', '<', $asOfEnd)
            ->when($branchId !== null, fn ($query) => $query->where('branch_id', $branchId))
            ->get();

        $total = BigDecimal::zero();
        foreach ($invoices as $invoice) {
            $allocated = $this->salesAllocationsAsOf((int) $invoice->getKey(), $asOfEnd);
            $returns = $this->salesReturnsAsOf((int) $invoice->getKey(), $asOfEnd);
            $total = $total->plus(
                BigDecimal::of((string) $invoice->total_amount)
                    ->minus($allocated)
                    ->minus($returns)
                    ->multipliedBy(BigDecimal::of((string) $invoice->exchange_rate)),
            );
        }

        if ($branchId === null) {
            $total = $total->plus(BigDecimal::of((string) Customer::query()
                ->where('business_id', $business->getKey())
                ->sum('opening_balance')));
        }

        return $total->toScale(4, RoundingMode::HalfUp);
    }

    private function payablesSubledger(Business $business, CarbonImmutable $asOfEnd, ?int $branchId): BigDecimal
    {
        /** @var Collection<int, PurchaseInvoice> $invoices */
        $invoices = PurchaseInvoice::query()
            ->where('business_id', $business->getKey())
            ->where('status', PurchaseInvoice::STATUS_POSTED)
            ->where('created_at', '<', $asOfEnd)
            ->when($branchId !== null, fn ($query) => $query->where('branch_id', $branchId))
            ->get();

        $total = BigDecimal::zero();
        foreach ($invoices as $invoice) {
            $allocated = $this->purchaseAllocationsAsOf((int) $invoice->getKey(), $asOfEnd);
            $returned = $this->purchaseReturnsAsOf((int) $invoice->getKey(), $asOfEnd);
            $credited = $this->purchaseCreditsAsOf((int) $invoice->getKey(), $asOfEnd);
            $total = $total->plus(
                BigDecimal::of((string) $invoice->total_amount)
                    ->minus($allocated)
                    ->minus($returned)
                    ->minus($credited)
                    ->multipliedBy(BigDecimal::of((string) $invoice->exchange_rate)),
            );
        }

        if ($branchId === null) {
            $total = $total->plus(BigDecimal::of((string) Supplier::query()
                ->where('business_id', $business->getKey())
                ->sum('opening_balance')));
        }

        return $total->toScale(4, RoundingMode::HalfUp);
    }

    private function advancesSubledger(Business $business, CarbonImmutable $asOfEnd, ?int $branchId, string $partyType): BigDecimal
    {
        /** @var Collection<int, Payment> $receipts */
        $receipts = Payment::query()
            ->where('business_id', $business->getKey())
            ->where('party_type', $partyType)
            ->where('payment_type', $partyType === 'customer' ? Payment::TYPE_RECEIPT : Payment::TYPE_PAYMENT)
            ->where('status', Payment::STATUS_POSTED)
            ->where('created_at', '<', $asOfEnd)
            ->when($branchId !== null, fn ($query) => $query->where('branch_id', $branchId))
            ->get();

        $total = BigDecimal::zero();
        foreach ($receipts as $receipt) {
            $allocated = BigDecimal::of((string) PaymentAllocation::query()
                ->where('payment_id', $receipt->getKey())
                ->where('status', PaymentAllocation::STATUS_ACTIVE)
                ->where('created_at', '<', $asOfEnd)
                ->sum('allocated_amount'));
            $total = $total->plus(
                BigDecimal::of((string) $receipt->total_amount)
                    ->minus($allocated)
                    ->multipliedBy(BigDecimal::of((string) $receipt->exchange_rate)),
            );
        }

        return $total->toScale(4, RoundingMode::HalfUp);
    }

    private function inventorySubledger(Business $business, ?int $branchId): BigDecimal
    {
        $query = StockBalance::query()->where('business_id', $business->getKey());
        if ($branchId !== null) {
            $warehouseIds = Warehouse::query()
                ->where('business_id', $business->getKey())
                ->where('branch_id', $branchId)
                ->pluck('id')
                ->all();
            $query->whereIn('warehouse_id', $warehouseIds);
        }

        $total = BigDecimal::zero();
        foreach ($query->orderBy('id')->get() as $balance) {
            $total = $total->plus(
                BigDecimal::of((string) $balance->on_hand)
                    ->multipliedBy(BigDecimal::of((string) $balance->average_cost)),
            );
        }

        return $total->toScale(4, RoundingMode::HalfUp);
    }

    private function chequesSubledger(Business $business, string $direction): BigDecimal
    {
        if ($direction === Cheque::DIRECTION_RECEIVED) {
            $statuses = [Cheque::STATUS_IN_HAND, Cheque::STATUS_DEPOSITED];
        } else {
            $statuses = [Cheque::STATUS_ISSUED];
        }

        return BigDecimal::of((string) Cheque::query()
            ->where('business_id', $business->getKey())
            ->where('direction', $direction)
            ->whereIn('status', $statuses)
            ->sum('amount'))
            ->toScale(4, RoundingMode::HalfUp);
    }

    private function cashBalanceAsOf(CashAccount $account, CarbonImmutable $asOfEnd, ?int $branchId): BigDecimal
    {
        $posted = (string) CashAccountMovement::query()
            ->where('cash_account_id', $account->getKey())
            ->whereIn('posting_status', [CashAccountMovement::STATUS_POSTED, CashAccountMovement::STATUS_REVERSED])
            ->where('transaction_at', '<', $asOfEnd)
            ->when($branchId !== null, fn ($query) => $query->where('branch_id', $branchId))
            ->sum('signed_amount');

        return BigDecimal::of((string) $account->opening_balance)
            ->plus(BigDecimal::of($posted))
            ->toScale(4, RoundingMode::HalfUp);
    }

    private function employeeCustodySubledger(Business $business, string $asOfDate, CarbonImmutable $asOfEnd): BigDecimal
    {
        /** @var Collection<int, EmployeeCustody> $rows */
        $rows = EmployeeCustody::query()
            ->where('business_id', $business->getKey())
            ->where('issued_date', '<=', $asOfDate)
            ->get();

        $total = BigDecimal::zero();
        foreach ($rows as $row) {
            $settled = BigDecimal::of((string) EmployeeCustodySettlement::query()
                ->where('custody_id', $row->getKey())
                ->where('settled_at', '<=', $asOfDate)
                ->sum('amount'));
            // returned_at is a datetime (UTC) — compare against
            // the exclusive UTC bound, not the date string, or a
            // return made during the as-of day would be missed.
            $returned = $row->returned_at !== null && $row->returned_at < $asOfEnd
                ? BigDecimal::of((string) $row->returned_amount)
                : BigDecimal::zero();
            $total = $total->plus(
                BigDecimal::of((string) $row->amount)->minus($settled)->minus($returned),
            );
        }

        return $total->toScale(4, RoundingMode::HalfUp);
    }

    private function employeeAdvancesSubledger(Business $business, string $asOfDate): BigDecimal
    {
        /** @var Collection<int, EmployeeAdvance> $rows */
        $rows = EmployeeAdvance::query()
            ->where('business_id', $business->getKey())
            ->where('issued_date', '<=', $asOfDate)
            ->get();

        $total = BigDecimal::zero();
        foreach ($rows as $row) {
            // Repayments are dated rows (repaid_at is a date);
            // the installments' paid_at is only set when an
            // installment is FULLY paid, so a partial fill
            // would be missed if it were summed from them.
            $repaid = BigDecimal::of((string) EmployeeAdvanceRepayment::query()
                ->where('advance_id', $row->getKey())
                ->where('repaid_at', '<=', $asOfDate)
                ->sum('amount'));
            $total = $total->plus(BigDecimal::of((string) $row->amount)->minus($repaid));
        }

        return $total->toScale(4, RoundingMode::HalfUp);
    }

    private function salesAllocationsAsOf(int $invoiceId, CarbonImmutable $asOfEnd): BigDecimal
    {
        $payments = BigDecimal::of((string) PaymentAllocation::query()
            ->where('allocatable_type', 'sales_invoice')
            ->where('allocatable_id', (string) $invoiceId)
            ->where('status', PaymentAllocation::STATUS_ACTIVE)
            ->where('created_at', '<', $asOfEnd)
            ->sum('allocated_amount'));
        $cheques = BigDecimal::of((string) ChequeAllocation::query()
            ->where('allocatable_type', 'sales_invoice')
            ->where('allocatable_id', (string) $invoiceId)
            ->where('status', ChequeAllocation::STATUS_ACTIVE)
            ->where('created_at', '<', $asOfEnd)
            ->sum('allocated_amount'));

        return $payments->plus($cheques);
    }

    private function salesReturnsAsOf(int $invoiceId, CarbonImmutable $asOfEnd): BigDecimal
    {
        /** @var Collection<int, SalesReturn> $returns */
        $returns = SalesReturn::query()
            ->where('sales_invoice_id', $invoiceId)
            ->where('status', SalesReturn::STATUS_POSTED)
            ->where('created_at', '<', $asOfEnd)
            ->get(['total_amount', 'applied_amount']);

        $total = BigDecimal::zero();
        foreach ($returns as $return) {
            $total = $total->plus(
                BigDecimal::of((string) $return->total_amount)
                    ->minus(BigDecimal::of((string) $return->applied_amount)),
            );
        }

        return $total;
    }

    private function purchaseAllocationsAsOf(int $invoiceId, CarbonImmutable $asOfEnd): BigDecimal
    {
        $payments = BigDecimal::of((string) PaymentAllocation::query()
            ->where('allocatable_type', 'purchase_invoice')
            ->where('allocatable_id', (string) $invoiceId)
            ->where('status', PaymentAllocation::STATUS_ACTIVE)
            ->where('created_at', '<', $asOfEnd)
            ->sum('allocated_amount'));
        $cheques = BigDecimal::of((string) ChequeAllocation::query()
            ->where('allocatable_type', 'purchase_invoice')
            ->where('allocatable_id', (string) $invoiceId)
            ->where('status', ChequeAllocation::STATUS_ACTIVE)
            ->where('created_at', '<', $asOfEnd)
            ->sum('allocated_amount'));

        return $payments->plus($cheques);
    }

    private function purchaseReturnsAsOf(int $invoiceId, CarbonImmutable $asOfEnd): BigDecimal
    {
        return BigDecimal::of((string) PurchaseReturn::query()
            ->join('purchase_return_lines', 'purchase_returns.id', '=', 'purchase_return_lines.purchase_return_id')
            ->where('purchase_returns.purchase_invoice_id', $invoiceId)
            ->where('purchase_returns.status', PurchaseReturn::STATUS_POSTED)
            ->where('purchase_returns.created_at', '<', $asOfEnd)
            ->sum('purchase_return_lines.line_total'));
    }

    private function purchaseCreditsAsOf(int $invoiceId, CarbonImmutable $asOfEnd): BigDecimal
    {
        return BigDecimal::of((string) SupplierCredit::query()
            ->where('purchase_invoice_id', $invoiceId)
            ->where('created_at', '<', $asOfEnd)
            ->sum('amount'));
    }

    // -- exceptions ------------------------------------------------------

    /**
     * @return list<array{type: string, severity: string, label: string, amount: string|null, source_type: string, source_id: int, url: string}>
     */
    private function missingPostingExceptions(Business $business, ?int $branchId): array
    {
        $out = [];
        $businessId = (int) $business->getKey();

        /** @var Collection<int, SalesInvoice> $invoices */
        $invoices = SalesInvoice::query()
            ->where('business_id', $businessId)
            ->where('status', SalesInvoice::STATUS_POSTED)
            ->when($branchId !== null, fn ($query) => $query->where('branch_id', $branchId))
            ->get();
        foreach ($invoices as $invoice) {
            if ($invoice->journalEntry() === null) {
                $out[] = $this->exception('missing_posting', 'error', (string) trans('reconciliation.exc_missing_posting_invoice', ['number' => $invoice->document_number]), (string) $invoice->total_amount, 'sales_invoice', (int) $invoice->getKey(), route('businesses.sales.invoices.show', [$business, $invoice]));
            }
        }

        /** @var Collection<int, PurchaseInvoice> $pinvoices */
        $pinvoices = PurchaseInvoice::query()
            ->where('business_id', $businessId)
            ->where('status', PurchaseInvoice::STATUS_POSTED)
            ->when($branchId !== null, fn ($query) => $query->where('branch_id', $branchId))
            ->get();
        foreach ($pinvoices as $invoice) {
            if ($invoice->journalEntry() === null) {
                $out[] = $this->exception('missing_posting', 'error', (string) trans('reconciliation.exc_missing_posting_invoice', ['number' => $invoice->document_number]), (string) $invoice->total_amount, 'purchase_invoice', (int) $invoice->getKey(), route('businesses.purchasing.invoices.show', [$business, $invoice]));
            }
        }

        /** @var Collection<int, Payment> $payments */
        $payments = Payment::query()
            ->where('business_id', $businessId)
            ->where('status', Payment::STATUS_POSTED)
            ->when($branchId !== null, fn ($query) => $query->where('branch_id', $branchId))
            ->get();
        foreach ($payments as $payment) {
            if ($this->journalFor('payment', (int) $payment->getKey(), $businessId) === null) {
                $out[] = $this->exception('missing_posting', 'error', (string) trans('reconciliation.exc_missing_posting_payment', ['number' => $payment->document_number]), (string) $payment->total_amount, 'payment', (int) $payment->getKey(), route('businesses.payments.show', [$business, $payment]));
            }
        }

        /** @var Collection<int, Expense> $expenses */
        $expenses = Expense::query()
            ->where('business_id', $businessId)
            ->where('status', '!=', Expense::STATUS_CANCELLED)
            ->when($branchId !== null, fn ($query) => $query->where('branch_id', $branchId))
            ->get();
        foreach ($expenses as $expense) {
            if ($expense->accrual_journal_entry_id === null) {
                $out[] = $this->exception('missing_posting', 'error', (string) trans('reconciliation.exc_missing_posting_expense', ['number' => $expense->expense_number]), (string) $expense->total_amount, 'expense', (int) $expense->getKey(), route('businesses.expenses.show', [$business, $expense]));
            }
        }

        /** @var Collection<int, Cheque> $cheques */
        $cheques = Cheque::query()
            ->where('business_id', $businessId)
            ->where('status', '!=', Cheque::STATUS_CANCELLED)
            ->when($branchId !== null, fn ($query) => $query->where('branch_id', $branchId))
            ->get();
        foreach ($cheques as $cheque) {
            if ($cheque->receipt_journal_entry_id === null) {
                $out[] = $this->exception('missing_posting', 'error', (string) trans('reconciliation.exc_missing_posting_cheque', ['number' => $cheque->document_number]), (string) $cheque->amount, 'cheque', (int) $cheque->getKey(), route('businesses.cheques.show', [$business, $cheque]));
            }
        }

        return $out;
    }

    /**
     * A duplicate posting is the SAME document posted twice:
     * two POSTED journals sharing one document number AND an
     * identical line set (same accounts, same debits/credits).
     * A shared number alone is not a duplicate — an advance
     * and its repayments deliberately reuse the advance's
     * number (ADV-0001) with different amounts.
     *
     * @return list<array{type: string, severity: string, label: string, amount: string|null, source_type: string, source_id: int, url: string}>
     */
    private function duplicatePostingExceptions(Business $business, ?int $branchId): array
    {
        $out = [];

        /** @var Collection<int, JournalEntry> $entries */
        $entries = JournalEntry::query()
            ->where('business_id', $business->getKey())
            ->where('status', JournalEntry::STATUS_POSTED)
            ->when($branchId !== null, fn ($query) => $query->where('branch_id', $branchId))
            ->orderBy('id')
            ->get(['id', 'document_number', 'source_type', 'source_id']);

        $groups = [];
        foreach ($entries as $entry) {
            $groups[(string) $entry->document_number][] = $entry;
        }

        foreach ($groups as $number => $group) {
            if (count($group) < 2) {
                continue;
            }
            $seen = [];
            foreach ($group as $entry) {
                $signature = $this->journalSignature((int) $entry->getKey());
                if (isset($seen[$signature])) {
                    $out[] = $this->exception('duplicate_posting', 'error', (string) trans('reconciliation.exc_duplicate_posting', ['number' => $number]), null, 'journal_entry', (int) $entry->getKey(), route('businesses.accounting.journals.show', [$business, $entry]));
                } else {
                    $seen[$signature] = true;
                }
            }
        }

        return $out;
    }

    private function journalSignature(int $journalId): string
    {
        /** @var Collection<int, JournalEntryLine> $lines */
        $lines = JournalEntryLine::query()
            ->where('journal_entry_id', $journalId)
            ->orderBy('gl_account_id')
            ->orderBy('base_debit')
            ->orderBy('base_credit')
            ->get(['gl_account_id', 'base_debit', 'base_credit']);

        $parts = [];
        foreach ($lines as $line) {
            $parts[] = $line->gl_account_id.':'.(string) $line->base_debit.':'.(string) $line->base_credit;
        }

        return implode('|', $parts);
    }

    /**
     * @return list<array{type: string, severity: string, label: string, amount: string|null, source_type: string, source_id: int, url: string}>
     */
    private function orphanAllocationExceptions(Business $business, ?int $branchId): array
    {
        $out = [];
        $businessId = (int) $business->getKey();

        /** @var Collection<int, PaymentAllocation> $allocations */
        $allocations = PaymentAllocation::query()
            ->whereHas('payment', fn ($query) => $query->where('business_id', $businessId)->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId)))
            ->where('status', PaymentAllocation::STATUS_ACTIVE)
            ->get();
        foreach ($allocations as $allocation) {
            $target = $this->allocatableTarget($allocation->allocatable_type, (string) $allocation->allocatable_id);
            if ($target === null) {
                $out[] = $this->exception('orphan_allocation', 'error', (string) trans('reconciliation.exc_orphan_allocation', ['number' => $allocation->payment->document_number]), (string) $allocation->allocated_amount, 'payment', (int) $allocation->payment_id, route('businesses.payments.show', [$business, $allocation->payment_id]));
            } elseif ($target['cancelled']) {
                $out[] = $this->exception('orphan_allocation', 'error', (string) trans('reconciliation.exc_orphan_allocation_cancelled', ['number' => $allocation->payment->document_number]), (string) $allocation->allocated_amount, 'payment', (int) $allocation->payment_id, route('businesses.payments.show', [$business, $allocation->payment_id]));
            }
        }

        /** @var Collection<int, ChequeAllocation> $chequeAllocations */
        $chequeAllocations = ChequeAllocation::query()
            ->whereHas('cheque', fn ($query) => $query->where('business_id', $businessId)->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId)))
            ->where('status', ChequeAllocation::STATUS_ACTIVE)
            ->get();
        foreach ($chequeAllocations as $allocation) {
            $target = $this->allocatableTarget($allocation->allocatable_type, (string) $allocation->allocatable_id);
            if ($target === null || $target['cancelled']) {
                $out[] = $this->exception('orphan_allocation', 'error', (string) trans('reconciliation.exc_orphan_allocation_cheque', ['number' => $allocation->cheque->document_number]), (string) $allocation->allocated_amount, 'cheque', (int) $allocation->cheque_id, route('businesses.cheques.show', [$business, $allocation->cheque_id]));
            }
        }

        return $out;
    }

    /**
     * @return array{cancelled: bool}|null
     */
    private function allocatableTarget(string $type, string $id): ?array
    {
        if ($type === 'sales_invoice') {
            $invoice = SalesInvoice::query()->where('id', $id)->first();
            if ($invoice === null) {
                return null;
            }

            return ['cancelled' => $invoice->status === SalesInvoice::STATUS_CANCELLED];
        }

        if ($type === 'purchase_invoice') {
            $invoice = PurchaseInvoice::query()->where('id', $id)->first();
            if ($invoice === null) {
                return null;
            }

            return ['cancelled' => $invoice->status === PurchaseInvoice::STATUS_CANCELLED_BY_REVERSAL];
        }

        return null;
    }

    /**
     * @return list<array{type: string, severity: string, label: string, amount: string|null, source_type: string, source_id: int, url: string}>
     */
    private function allocationExceedsPaymentExceptions(Business $business, ?int $branchId): array
    {
        $out = [];

        /** @var Collection<int, Payment> $payments */
        $payments = Payment::query()
            ->where('business_id', $business->getKey())
            ->where('status', Payment::STATUS_POSTED)
            ->when($branchId !== null, fn ($query) => $query->where('branch_id', $branchId))
            ->get();
        foreach ($payments as $payment) {
            $allocated = BigDecimal::of((string) PaymentAllocation::query()
                ->where('payment_id', $payment->getKey())
                ->where('status', PaymentAllocation::STATUS_ACTIVE)
                ->sum('allocated_amount'));
            $excess = $allocated->minus(BigDecimal::of((string) $payment->total_amount));
            if ($excess->isPositive()) {
                $out[] = $this->exception('allocation_exceeds_payment', 'error', (string) trans('reconciliation.exc_allocation_exceeds_payment', ['number' => $payment->document_number]), $this->str($excess->multipliedBy(BigDecimal::of((string) $payment->exchange_rate))->toScale(4, RoundingMode::HalfUp)), 'payment', (int) $payment->getKey(), route('businesses.payments.show', [$business, $payment]));
            }
        }

        return $out;
    }

    /**
     * @return list<array{type: string, severity: string, label: string, amount: string|null, source_type: string, source_id: int, url: string}>
     */
    private function reversedPaymentExceptions(Business $business, ?int $branchId): array
    {
        $out = [];
        $businessId = (int) $business->getKey();

        /** @var Collection<int, Payment> $payments */
        $payments = Payment::query()
            ->where('business_id', $businessId)
            ->where('status', Payment::STATUS_REVERSED)
            ->when($branchId !== null, fn ($query) => $query->where('branch_id', $branchId))
            ->get();
        foreach ($payments as $payment) {
            $journal = $this->journalFor('payment', (int) $payment->getKey(), $businessId);
            if ($journal !== null && $journal->status === JournalEntry::STATUS_POSTED) {
                $out[] = $this->exception('reversed_payment_open_journal', 'error', (string) trans('reconciliation.exc_reversed_payment_open_journal', ['number' => $payment->document_number]), (string) $payment->total_amount, 'payment', (int) $payment->getKey(), route('businesses.payments.show', [$business, $payment]));
            }
        }

        return $out;
    }

    /**
     * @return list<array{type: string, severity: string, label: string, amount: string|null, source_type: string, source_id: int, url: string}>
     */
    private function wrongBranchExceptions(Business $business, ?int $branchId): array
    {
        $out = [];
        $businessId = (int) $business->getKey();

        /** @var Collection<int, JournalEntry> $entries */
        $entries = JournalEntry::query()
            ->where('business_id', $businessId)
            ->where('status', JournalEntry::STATUS_POSTED)
            ->whereNotNull('branch_id')
            ->when($branchId !== null, fn ($query) => $query->where('branch_id', $branchId))
            ->get(['id', 'branch_id', 'source_type', 'source_id', 'document_number']);
        foreach ($entries as $entry) {
            $documentBranch = $this->sourceDocumentBranch((string) $entry->source_type, (int) $entry->source_id);
            if ($documentBranch !== null && $documentBranch !== (int) $entry->branch_id) {
                $out[] = $this->exception('wrong_branch_mapping', 'warning', (string) trans('reconciliation.exc_wrong_branch', ['number' => $entry->document_number]), null, 'journal_entry', (int) $entry->getKey(), route('businesses.accounting.journals.show', [$business, $entry]));
            }
        }

        /** @var Collection<int, CashAccountMovement> $movements */
        $movements = CashAccountMovement::query()
            ->where('business_id', $businessId)
            ->when($branchId !== null, fn ($query) => $query->where('branch_id', $branchId))
            ->get(['id', 'cash_account_id', 'currency', 'source_type', 'source_id']);
        $accountCurrencies = [];
        foreach ($movements as $movement) {
            $accountId = (int) $movement->cash_account_id;
            if (! isset($accountCurrencies[$accountId])) {
                $account = CashAccount::query()->where('id', $accountId)->first();
                $accountCurrencies[$accountId] = $account === null ? null : (string) $account->currency;
            }
            if ($accountCurrencies[$accountId] !== null && (string) $movement->currency !== $accountCurrencies[$accountId]) {
                $out[] = $this->exception('wrong_branch_mapping', 'warning', (string) trans('reconciliation.exc_wrong_currency'), null, 'cash_account_movement', (int) $movement->getKey(), route('businesses.cash-accounts.index', $business));
            }
        }

        return $out;
    }

    private function sourceDocumentBranch(string $sourceType, int $sourceId): ?int
    {
        return match ($sourceType) {
            'sales_invoice' => SalesInvoice::query()->where('id', $sourceId)->value('branch_id'),
            'purchase_invoice' => PurchaseInvoice::query()->where('id', $sourceId)->value('branch_id'),
            'payment' => Payment::query()->where('id', $sourceId)->value('branch_id'),
            'expense' => Expense::query()->where('id', $sourceId)->value('branch_id'),
            'cheque' => Cheque::query()->where('id', $sourceId)->value('branch_id'),
            default => null,
        };
    }

    private function journalFor(string $sourceType, int $sourceId, int $businessId): ?JournalEntry
    {
        return JournalEntry::query()
            ->where('business_id', $businessId)
            ->where('source_type', $sourceType)
            ->where('source_id', $sourceId)
            ->first();
    }

    /**
     * @return array{type: string, severity: string, label: string, amount: string|null, source_type: string, source_id: int, url: string}
     */
    private function exception(string $type, string $severity, string $label, ?string $amount, string $sourceType, int $sourceId, string $url): array
    {
        return [
            'type' => $type,
            'severity' => $severity,
            'label' => $label,
            'amount' => $amount,
            'source_type' => $sourceType,
            'source_id' => $sourceId,
            'url' => $url,
        ];
    }

    private function str(BigDecimal $value): string
    {
        return $value->toScale(4, RoundingMode::HalfUp)->__toString();
    }
}
