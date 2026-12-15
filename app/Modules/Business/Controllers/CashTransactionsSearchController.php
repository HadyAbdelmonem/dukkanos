<?php

declare(strict_types=1);

namespace App\Modules\Business\Controllers;

use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\CashAccountMovement;
use App\Modules\Business\Services\CashAccountStatementService;
use App\Modules\Business\Services\DayCloseService;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Business\Support\DayCloseCategory;
use App\Modules\Parties\Models\Customer;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Payments\Models\PaymentAllocation;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Sales\Models\SalesInvoice;
use App\Shared\LinkedRecords\LinkedRecordsService;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * F9.1: the global transaction search over the cash-account
 * movement ledger. Every payment creates movements, so the
 * movement ledger is the complete transaction set.
 *
 * Permission-scoped FIRST: the query is restricted to the accounts
 * the user may view (`cash_account.view`, the same per-record
 * filter as the accounts index) before any other filter runs, so
 * a search can never leak a movement on an account the user
 * cannot see. Each row links to its account ledger and, when the
 * F5.10 seam knows the source document, to the source itself.
 */
final class CashTransactionsSearchController
{
    use ResolvesBusiness;

    public function __construct(
        private readonly PermissionService $permissions,
        private readonly CashAccountStatementService $statement,
        private readonly LinkedRecordsService $linkedRecords,
    ) {}

    public function index(int $business, Request $request): Response
    {
        $business = $this->accessibleBusiness($business);

        Gate::authorize('viewAny', [CashAccount::class, $business]);

        $user = $this->user();

        $visibleIds = CashAccount::query()
            ->where('business_id', $business->getKey())
            ->get(['id', 'branch_id'])
            ->filter(fn (CashAccount $account) => $this->permissions->userCan(
                $user, $business, 'cash_account.view', branchId: $account->branch_id, cashAccountId: $account->getKey()
            ))
            ->map(fn (CashAccount $account) => $account->getKey())
            ->values()
            ->all();

        $query = CashAccountMovement::query()
            ->where('business_id', $business->getKey())
            ->whereIn('cash_account_id', $visibleIds)
            ->with('method')
            ->orderByDesc('transaction_at')
            ->orderByDesc('id');

        $q = trim((string) $request->query('q', ''));

        if ($q !== '') {
            $query->where(function ($where) use ($q, $business) {
                $where->where('movement_number', 'like', '%'.$q.'%')
                    ->orWhere('source_number', 'like', '%'.$q.'%')
                    ->orWhere('external_reference', 'like', '%'.$q.'%');

                // An exact amount match: "50" finds both a +50.00
                // receipt and a −50.00 payout.
                if (is_numeric($q)) {
                    $amount = (string) BigDecimal::of($q)->toScale(4);
                    $where->orWhere('signed_amount', $amount)
                        ->orWhere('signed_amount', (string) BigDecimal::of($q)->negated()->toScale(4));
                }

                // A party name: match customers/suppliers by name,
                // then their movements.
                $customerIds = Customer::query()
                    ->where('business_id', $business->getKey())
                    ->where('name', 'like', '%'.$q.'%')
                    ->pluck('id')
                    ->all();
                $supplierIds = Supplier::query()
                    ->where('business_id', $business->getKey())
                    ->where('name', 'like', '%'.$q.'%')
                    ->pluck('id')
                    ->all();

                if ($customerIds !== []) {
                    $where->orWhere(function ($party) use ($customerIds) {
                        $party->where('counterparty_type', 'customer')->whereIn('counterparty_id', $customerIds);
                    });
                }

                if ($supplierIds !== []) {
                    $where->orWhere(function ($party) use ($supplierIds) {
                        $party->where('counterparty_type', 'supplier')->whereIn('counterparty_id', $supplierIds);
                    });
                }

                // An invoice number: the movement's source is the
                // payment, so match through its allocations.
                $paymentIds = $this->paymentIdsForInvoiceNumber($business, $q);

                if ($paymentIds !== []) {
                    $where->orWhere(function ($source) use ($paymentIds) {
                        $source->where('source_type', 'payment')->whereIn('source_id', $paymentIds);
                    });
                }
            });
        }

        $accountId = $request->integer('account_id');
        if ($accountId !== 0 && in_array($accountId, $visibleIds, true)) {
            $query->where('cash_account_id', $accountId);
        }

        $branchId = $request->integer('branch_id');
        if ($branchId !== 0) {
            $query->where('branch_id', $branchId);
        }

        $methodId = $request->integer('method_id');
        if ($methodId !== 0) {
            $query->where('payment_method_id', $methodId);
        }

        $userId = $request->integer('user_id');
        if ($userId !== 0) {
            $query->where('created_by', $userId);
        }

        $direction = (string) $request->query('direction', '');
        if (in_array($direction, [CashAccountMovement::DIRECTION_IN, CashAccountMovement::DIRECTION_OUT], true)) {
            $query->where('direction', $direction);
        }

        // Drill-down from a day-close category (F9.8, E9.14): a
        // comma-separated list of movement types, silently
        // dropping anything outside TYPES.
        $movementTypes = array_values(array_intersect(
            array_filter(explode(',', (string) $request->query('movement_type', ''))),
            CashAccountMovement::TYPES,
        ));

        if ($movementTypes !== []) {
            $query->whereIn('movement_type', $movementTypes);
        }

        // Drill-down from a day-close category (F9.8, E9.14): the
        // sales-receipts / collections split is by allocation date,
        // not by movement type (both are customer_collection), so
        // the category is resolved through the day-close service
        // for the requested account and day.
        $category = (string) $request->query('category', '');
        if (in_array($category, [DayCloseCategory::SALES_RECEIPTS, DayCloseCategory::COLLECTIONS], true)) {
            $categoryDate = $this->parseDate($request->query('date_from'));
            $categoryAccount = $request->integer('account_id');

            if ($categoryDate !== null && $categoryAccount !== 0 && in_array($categoryAccount, $visibleIds, true)) {
                $ids = app(DayCloseService::class)->movementIdsForCategory(
                    $business,
                    $categoryDate->toDateString(),
                    $categoryAccount,
                    $category,
                );
                $query->whereIn('id', $ids);
            }
        }

        $dateFrom = $this->parseDate($request->query('date_from'));
        $dateTo = $this->parseDate($request->query('date_to'));

        if ($dateFrom !== null) {
            $query->where('transaction_at', '>=', $dateFrom->startOfDay());
        }

        if ($dateTo !== null) {
            $query->where('transaction_at', '<=', $dateTo->endOfDay());
        }

        $movements = $query->paginate(25)->withQueryString();

        $enriched = $this->statement->enrich($movements->getCollection());
        $accountNames = CashAccount::query()
            ->whereIn('id', $visibleIds)
            ->get(['id', 'name_ar'])
            ->mapWithKeys(fn (CashAccount $account) => [$account->getKey() => $account->name_ar])
            ->all();

        $rows = collect($enriched)->map(function (array $row) use ($business, $user, $accountNames): array {
            $source = $this->linkedRecords->forRecordOrNull($business, $user, $row['source_type'], $row['source_id'] ?? '');

            return [
                ...$row,
                'account_id' => $row['cash_account_id'] ?? null,
                'account_name' => $accountNames[$row['cash_account_id'] ?? 0] ?? null,
                'ledger_url' => isset($row['cash_account_id'])
                    ? '/businesses/'.$business->getKey().'/cash-accounts/'.$row['cash_account_id'].'/movements'
                    : null,
                'source_url' => $source['url'] ?? null,
                'source_label' => $source['label'] ?? null,
            ];
        });

        $movements->setCollection($rows);

        return Inertia::render('Business/CashAccounts/Search', [
            'business' => ['id' => $business->getKey(), 'name' => $business->name],
            'movements' => $movements,
            'filters' => [
                'q' => $q,
                'account_id' => $accountId === 0 ? null : $accountId,
                'branch_id' => $branchId === 0 ? null : $branchId,
                'method_id' => $methodId === 0 ? null : $methodId,
                'user_id' => $userId === 0 ? null : $userId,
                'direction' => $direction === '' ? null : $direction,
                'date_from' => $dateFrom?->toDateString(),
                'date_to' => $dateTo?->toDateString(),
            ],
            'accounts' => CashAccount::query()
                ->whereIn('id', $visibleIds)
                ->orderBy('id')
                ->get(['id', 'name_ar', 'name_en'])
                ->map(fn (CashAccount $account) => ['id' => $account->getKey(), 'name_ar' => $account->name_ar, 'name_en' => $account->name_en])
                ->all(),
        ]);
    }

    private function parseDate(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($value, 'Africa/Cairo');
        } catch (InvalidFormatException) {
            return null;
        }
    }

    /**
     * The payment ids allocated to a sales or purchase invoice whose
     * document number matches $q — the bridge that lets the search
     * find a movement by its invoice number, even though the
     * movement's own source is the payment.
     *
     * @return array<int, string>
     */
    private function paymentIdsForInvoiceNumber(Business $business, string $q): array
    {
        $salesIds = SalesInvoice::query()
            ->where('business_id', $business->getKey())
            ->where('document_number', 'like', '%'.$q.'%')
            ->pluck('id')
            ->map(fn ($id) => (string) $id)
            ->all();
        $purchaseIds = PurchaseInvoice::query()
            ->where('business_id', $business->getKey())
            ->where('document_number', 'like', '%'.$q.'%')
            ->pluck('id')
            ->map(fn ($id) => (string) $id)
            ->all();

        if ($salesIds === [] && $purchaseIds === []) {
            return [];
        }

        return PaymentAllocation::query()
            ->where('status', PaymentAllocation::STATUS_ACTIVE)
            ->where(function ($allocations) use ($salesIds, $purchaseIds) {
                if ($salesIds !== []) {
                    $allocations->orWhere(function ($sales) use ($salesIds) {
                        $sales->where('allocatable_type', 'sales_invoice')->whereIn('allocatable_id', $salesIds);
                    });
                }

                if ($purchaseIds !== []) {
                    $allocations->orWhere(function ($purchases) use ($purchaseIds) {
                        $purchases->where('allocatable_type', 'purchase_invoice')->whereIn('allocatable_id', $purchaseIds);
                    });
                }
            })
            ->distinct()
            ->pluck('payment_id')
            ->map(fn ($id) => (string) $id)
            ->all();
    }
}
