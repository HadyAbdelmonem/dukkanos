<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Accounting\Models\AccountMapping;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Models\JournalEntryLine;
use App\Modules\Accounting\Support\AccountMappingResolver;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\CashAccountMovement;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Payments\Actions\RecordPaymentAction;
use App\Modules\Payments\Actions\SeedDefaultPaymentMethodsAction;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentMethod;
use App\Modules\Purchasing\Actions\CloseSupplierRmaAction;
use App\Modules\Purchasing\Actions\CreatePurchaseInvoiceAction;
use App\Modules\Purchasing\Actions\CreatePurchaseReturnAction;
use App\Modules\Purchasing\Actions\CreateSupplierRmaAction;
use App\Modules\Purchasing\Actions\LogSupplierRmaAction;
use App\Modules\Purchasing\Actions\PostPurchaseInvoiceAction;
use App\Modules\Purchasing\Actions\PostPurchaseReturnAction;
use App\Modules\Purchasing\Actions\ResolveSupplierRmaAction;
use App\Modules\Purchasing\Actions\SendSupplierRmaAction;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Purchasing\Models\SupplierRma;
use Brick\Math\BigDecimal;
use Illuminate\Validation\ValidationException;

/** @return array{0: Business, 1: User, 2: Warehouse} */
function journalsBusiness(): array
{
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $branch = createBranch(['business_id' => $business->getKey()]);
    $warehouse = Warehouse::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $branch->getKey(),
    ]);

    app(SeedDefaultChartOfAccountsAction::class)($business, $owner);
    app(SeedDefaultAccountMappingsAction::class)($business, $owner);
    app(GenerateFiscalYearPeriodsAction::class)($business, 2026, $owner);
    app(SeedDefaultPaymentMethodsAction::class)($business);

    return [$business, $owner, $warehouse];
}

function journalsInvoice(Business $business, Warehouse $warehouse, Supplier $supplier, int $quantity, string $cost = '25', string $freight = '0'): PurchaseInvoice
{
    $product = createProduct(['business_id' => $business->getKey()]);

    $invoice = app(CreatePurchaseInvoiceAction::class)($business, [
        'supplier_id' => $supplier->getKey(),
        'warehouse_id' => $warehouse->getKey(),
        'branch_id' => null,
        'freight_amount' => $freight,
        'lines' => [[
            'product_id' => $product->getKey(),
            'variant_id' => null,
            'unit_id' => null,
            'unit_quantity' => (string) $quantity,
            'unit_cost' => $cost,
        ]],
    ], actingAsOwner());

    return app(PostPurchaseInvoiceAction::class)($business, $invoice->fresh(), 'journals-'.$invoice->getKey(), actingAsOwner());
}

/** @param array<int, array{allocatable_type: string, allocatable_id: string|int, allocated_amount: string}> $allocations
 * @param array<int, array<string, mixed>>|null $splits */
function journalsPay(Business $business, Supplier $supplier, string $total, array $allocations, User $owner, string $key, ?array $splits = null): Payment
{
    if ($splits === null) {
        $method = PaymentMethod::query()->where('business_id', $business->getKey())->where('code', 'cash')->firstOrFail();
        $account = CashAccount::factory()->create([
            'business_id' => $business->getKey(),
            'type' => CashAccount::TYPE_CASHBOX,
            'opening_balance' => '10000.0000',
        ]);
        $splits = [[
            'payment_method_id' => $method->getKey(),
            'cash_account_id' => $account->getKey(),
            'amount' => $total,
        ]];
    }

    return app(RecordPaymentAction::class)($business, [
        'payment_type' => 'payment',
        'party_type' => 'supplier',
        'party_id' => $supplier->getKey(),
        'total_amount' => $total,
    ], $splits, $allocations, $key, $owner);
}

/** The Payables GL balance for the business: credits minus debits on the payables account. */
function journalsPayablesGl(Business $business): string
{
    $account = AccountMappingResolver::accountFor($business, 'payables');

    $lines = JournalEntryLine::query()
        ->whereHas('entry', fn ($query) => $query->where('business_id', $business->getKey()))
        ->where('gl_account_id', $account->getKey())
        ->get(['debit', 'credit']);

    $credit = $lines->sum(fn ($line) => (float) $line->credit);
    $debit = $lines->sum(fn ($line) => (float) $line->debit);

    return number_format($credit - $debit, 4, '.', '');
}

/** The payables sub-ledger: the sum of every posted invoice's outstanding payable. */
function journalsPayablesSubledger(Business $business): string
{
    $total = 0.0;

    foreach (PurchaseInvoice::query()->where('business_id', $business->getKey())->where('status', PurchaseInvoice::STATUS_POSTED)->get() as $invoice) {
        $total += (float) $invoice->total_amount
            - (float) $invoice->allocatedAmount()
            - (float) $invoice->returnedAmount()
            - (float) $invoice->creditedAmount();
    }

    return number_format($total, 4, '.', '');
}

it('keeps the payables sub-ledger equal to the Payables GL through invoices, a partial payment, a return and an RMA credit', function () {
    [$business, $owner, $warehouse] = journalsBusiness();
    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);

    // Invoice A: 10 @ 25 = 250. Invoice B:
    // 4 @ 25 = 100 + freight 10 = 110.
    $invoiceA = journalsInvoice($business, $warehouse, $supplier, 10);
    $invoiceB = journalsInvoice($business, $warehouse, $supplier, 4, '25', '10');

    expect(journalsPayablesSubledger($business))->toBe('360.0000')
        ->and(journalsPayablesGl($business))->toBe('360.0000');

    // A partial payment of 100 on A.
    journalsPay($business, $supplier, '100.0000', [[
        'allocatable_type' => 'purchase_invoice',
        'allocatable_id' => $invoiceA->getKey(),
        'allocated_amount' => '100.0000',
    ]], $owner, 'journals-pay-a');

    expect(journalsPayablesSubledger($business))->toBe('260.0000')
        ->and(journalsPayablesGl($business))->toBe('260.0000');

    // A return of 2 @ 25 = 50 on A.
    $lineA = $invoiceA->lines()->firstOrFail();
    $productA = $lineA->product;
    $purchaseReturn = app(CreatePurchaseReturnAction::class)($business, $invoiceA->fresh(), [
        'supplier_id' => $supplier->getKey(),
        'warehouse_id' => $warehouse->getKey(),
        'disposition' => 'restock',
        'lines' => [[
            'purchase_invoice_line_id' => $lineA->getKey(),
            'product_id' => $productA->getKey(),
            'variant_id' => null,
            'unit_id' => null,
            'unit_quantity' => '2',
        ]],
    ], $owner);
    app(PostPurchaseReturnAction::class)($business, $purchaseReturn, $owner);

    expect(journalsPayablesSubledger($business))->toBe('210.0000')
        ->and(journalsPayablesGl($business))->toBe('210.0000');

    // An RMA credit of 1 @ 25 = 25 on B.
    $branch = $business->branches->first();
    $quarantine = Warehouse::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $branch->getKey(),
        'warehouse_type' => Warehouse::TYPE_QUARANTINE,
    ]);
    $lineB = $invoiceB->lines()->firstOrFail();
    $productB = $lineB->product;

    $rma = app(CreateSupplierRmaAction::class)($business, $invoiceB->fresh(), [
        'purchase_invoice_id' => $invoiceB->getKey(),
        'supplier_id' => $supplier->getKey(),
        'warehouse_id' => $warehouse->getKey(),
        'quarantine_warehouse_id' => $quarantine->getKey(),
        'lines' => [[
            'purchase_invoice_line_id' => $lineB->getKey(),
            'unit_quantity' => '1',
            'defect_description' => 'dead on arrival',
        ]],
    ], $owner);
    $rma = app(LogSupplierRmaAction::class)($business, $rma, [], $owner);
    $rma = app(SendSupplierRmaAction::class)($business, $rma, $owner);
    $rma = app(ResolveSupplierRmaAction::class)($business, $rma, ['outcome' => 'credited'], $owner);

    // The credit is 27.5000, not 25: the
    // RMA credits the line's landed cost
    // (the 10 freight spread over 4 units
    // is 2.5000 each).
    expect(journalsPayablesSubledger($business))->toBe('182.5000')
        ->and(journalsPayablesGl($business))->toBe('182.5000');
});

it('reconciles the quarantine stock with the open RMA lines', function () {
    [$business, $owner, $warehouse] = journalsBusiness();
    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);
    $invoice = journalsInvoice($business, $warehouse, $supplier, 10);
    $line = $invoice->lines()->firstOrFail();
    $product = $line->product;

    $branch = $business->branches->first();
    $quarantine = Warehouse::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $branch->getKey(),
        'warehouse_type' => Warehouse::TYPE_QUARANTINE,
    ]);

    $makeRma = function (string $quantity) use ($business, $owner, $supplier, $invoice, $line, $warehouse, $quarantine): SupplierRma {
        $rma = app(CreateSupplierRmaAction::class)($business, $invoice->fresh(), [
            'purchase_invoice_id' => $invoice->getKey(),
            'supplier_id' => $supplier->getKey(),
            'warehouse_id' => $warehouse->getKey(),
            'quarantine_warehouse_id' => $quarantine->getKey(),
            'lines' => [[
                'purchase_invoice_line_id' => $line->getKey(),
                'unit_quantity' => $quantity,
                'defect_description' => 'dead on arrival',
            ]],
        ], $owner);

        return app(LogSupplierRmaAction::class)($business, $rma, [], $owner);
    };

    $openRma = $makeRma('3');
    $closedRma = $makeRma('4');
    $closedRma = app(SendSupplierRmaAction::class)($business, $closedRma, $owner);
    $closedRma = app(ResolveSupplierRmaAction::class)($business, $closedRma, ['outcome' => 'replaced'], $owner);
    $closedRma = app(CloseSupplierRmaAction::class)($business, $closedRma, $owner);

    $quarantineOnHand = BigDecimal::of((string) StockBalance::query()
        ->where('business_id', $business->getKey())
        ->where('warehouse_id', $quarantine->getKey())
        ->where('product_id', $product->getKey())
        ->sum('on_hand'))
        ->toScale(3)
        ->__toString();

    // sqlite strips the trailing zeros
    // from a raw sum — re-scale it (the
    // F7.6 lesson).
    $openClaimed = BigDecimal::of((string) SupplierRma::query()
        ->where('business_id', $business->getKey())
        ->whereIn('status', [SupplierRma::STATUS_LOGGED, SupplierRma::STATUS_SENT])
        ->join('supplier_rma_lines', 'supplier_rma_lines.supplier_rma_id', '=', 'supplier_rmas.id')
        ->where('supplier_rma_lines.product_id', $product->getKey())
        ->sum('supplier_rma_lines.base_quantity'))
        ->toScale(3)
        ->__toString();

    expect($quarantineOnHand)->toBe('3.000')
        ->and($openClaimed)->toBe('3.000');
});

it('posts a cash purchase as invoice plus immediate payment, leaving the payables GL at zero', function () {
    [$business, $owner, $warehouse] = journalsBusiness();
    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);
    $invoice = journalsInvoice($business, $warehouse, $supplier, 10);

    $method = PaymentMethod::query()->where('business_id', $business->getKey())->where('code', 'cash')->firstOrFail();
    $account = CashAccount::factory()->create([
        'business_id' => $business->getKey(),
        'type' => CashAccount::TYPE_CASHBOX,
        'opening_balance' => '10000.0000',
    ]);

    journalsPay($business, $supplier, '250.0000', [[
        'allocatable_type' => 'purchase_invoice',
        'allocatable_id' => $invoice->getKey(),
        'allocated_amount' => '250.0000',
    ]], $owner, 'journals-cash', [[
        'payment_method_id' => $method->getKey(),
        'cash_account_id' => $account->getKey(),
        'amount' => '250.0000',
    ]]);

    $cashBalance = (float) $account->opening_balance + (float) CashAccountMovement::query()
        ->where('business_id', $business->getKey())
        ->where('cash_account_id', $account->getKey())
        ->sum('signed_amount');

    expect(journalsPayablesGl($business))->toBe('0.0000')
        ->and($invoice->fresh()->allocatedAmount())->toBe('250.0000')
        ->and(number_format($cashBalance, 4, '.', ''))->toBe('9750.0000');
});

it('leaves nothing behind when a post is refused inside its transaction', function () {
    [$business, $owner, $warehouse] = journalsBusiness();
    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);
    $product = createProduct(['business_id' => $business->getKey()]);

    $invoice = app(CreatePurchaseInvoiceAction::class)($business, [
        'supplier_id' => $supplier->getKey(),
        'warehouse_id' => $warehouse->getKey(),
        'branch_id' => null,
        'lines' => [[
            'product_id' => $product->getKey(),
            'variant_id' => null,
            'unit_id' => null,
            'unit_quantity' => '10',
            'unit_cost' => '25',
        ]],
    ], $owner);

    // Unmap the inventory role: the post
    // refuses inside its transaction, after
    // the supplier lock and the stock locks
    // are held.
    AccountMapping::query()
        ->where('business_id', $business->getKey())
        ->where('system_role', 'inventory')
        ->delete();

    $refused = false;

    try {
        app(PostPurchaseInvoiceAction::class)($business, $invoice->fresh(), 'journals-refused-'.$invoice->getKey(), $owner);
    } catch (ValidationException) {
        $refused = true;
    }

    expect($refused)->toBeTrue()
        ->and($invoice->fresh()->status)->toBe(PurchaseInvoice::STATUS_DRAFT)
        ->and($invoice->fresh()->receipt()->exists())->toBeFalse()
        ->and(StockMovement::query()->where('business_id', $business->getKey())->count())->toBe(0)
        ->and(JournalEntry::query()->where('business_id', $business->getKey())->count())->toBe(0);
});

it('refuses a duplicate post with a different payload and keeps the original standing', function () {
    [$business, $owner, $warehouse] = journalsBusiness();
    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);
    $invoice = journalsInvoice($business, $warehouse, $supplier, 10);

    $refused = false;

    try {
        app(PostPurchaseInvoiceAction::class)($business, $invoice->fresh(), 'journals-dup-'.$invoice->getKey(), $owner);
    } catch (ValidationException $e) {
        $refused = $e->getMessage() !== '';
    }

    // The same key + the same payload replays
    // the original; a different key is a new
    // post attempt on a posted invoice, which
    // the action refuses.
    expect($refused)->toBeTrue()
        ->and($invoice->fresh()->status)->toBe(PurchaseInvoice::STATUS_POSTED)
        ->and(JournalEntry::query()->where('business_id', $business->getKey())->where('source_type', 'purchase_invoice')->count())->toBe(1);
});
