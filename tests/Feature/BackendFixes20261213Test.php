<?php

declare(strict_types=1);

use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Accounting\Models\AccountingPeriod;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Support\AccountMappingResolver;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\CashAccountMovement;
use App\Modules\Business\Services\ReportService;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Actions\ApproveStockTransferAction;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\StockTransfer;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Parties\Models\Customer;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Payments\Actions\ReversePaymentAction;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentAllocation;
use App\Modules\Payments\Models\PaymentMethod;
use App\Modules\Purchasing\Actions\CancelPurchaseInvoiceAction;
use App\Modules\Purchasing\Actions\PostPurchaseInvoiceAction;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Purchasing\Models\SupplierCredit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

function befixPeriodId(Business $business): int
{
    return (int) AccountingPeriod::query()
        ->where('business_id', $business->getKey())->orderByDesc('id')->value('id');
}

/** @return array{0: Business, 1: User, 2: Warehouse, 3: Warehouse} */
function befixBusiness(): array
{
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $branch = createBranch(['business_id' => $business->getKey()]);
    $whA = Warehouse::factory()->create(['business_id' => $business->getKey(), 'branch_id' => $branch->getKey()]);
    $whB = Warehouse::factory()->create(['business_id' => $business->getKey(), 'branch_id' => $branch->getKey()]);

    app(SeedDefaultChartOfAccountsAction::class)($business, $owner);
    app(SeedDefaultAccountMappingsAction::class)($business, $owner);
    app(GenerateFiscalYearPeriodsAction::class)($business, 2026, $owner);

    return [$business, $owner, $whA, $whB];
}

/** Posted purchase invoice: 10 @10 in whA + 5 @20 in whB = 200. */
function befixPostedPurchase(Business $business, Warehouse $whA, Warehouse $whB): PurchaseInvoice
{
    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);
    $product = createProduct(['business_id' => $business->getKey()]);
    $invoice = PurchaseInvoice::factory()->create([
        'business_id' => $business->getKey(),
        'supplier_id' => $supplier->getKey(),
        'warehouse_id' => $whA->getKey(),
        'status' => PurchaseInvoice::STATUS_POSTED,
        'total_amount' => '200.0000',
        'document_number' => 'PI-BEFIX-1',
    ]);
    $invoice->lines()->create([
        'product_id' => $product->getKey(), 'unit_quantity' => '15', 'base_quantity' => '15', 'conversion_factor_snapshot' => '1',
        'unit_cost' => '13.3333', 'line_total' => '200.0000', 'cost_snapshot' => '13.3333',
    ]);

    $inventory = AccountMappingResolver::accountFor($business, 'inventory');
    $payables = AccountMappingResolver::accountFor($business, 'payables');
    $journal = JournalEntry::create([
        'business_id' => $business->getKey(), 'period_id' => befixPeriodId($business), 'source_type' => 'purchase_invoice',
        'source_id' => $invoice->getKey(), 'document_number' => 'PI-BEFIX-1',
        'currency' => 'EGP', 'exchange_rate' => '1', 'status' => 'posted', 'created_by' => auth()->id(), 'payload_hash' => hash('sha256', uniqid()),
    ]);
    $journal->lines()->create(['gl_account_id' => $inventory->getKey(), 'debit' => '200', 'credit' => '0', 'base_debit' => '200', 'base_credit' => '0', 'currency' => 'EGP']);
    $journal->lines()->create(['gl_account_id' => $payables->getKey(), 'debit' => '0', 'credit' => '200', 'base_debit' => '0', 'base_credit' => '200', 'currency' => 'EGP']);

    foreach ([[$whA, '10', '10.0000'], [$whB, '5', '20.0000']] as [$wh, $qty, $cost]) {
        StockMovement::create([
            'business_id' => $business->getKey(), 'warehouse_id' => $wh->getKey(),
            'product_id' => $product->getKey(), 'movement_type' => StockMovement::TYPE_PURCHASE_RECEIPT,
            'source_type' => 'purchase_invoice', 'source_id' => $invoice->getKey(),
            'unit_quantity' => $qty, 'base_quantity' => $qty, 'unit_cost' => $cost,
        ]);
        StockBalance::factory()->create([
            'business_id' => $business->getKey(), 'warehouse_id' => $wh->getKey(),
            'product_id' => $product->getKey(), 'variant_key' => 0,
            'on_hand' => $qty, 'reserved' => '0.000', 'average_cost' => $cost,
        ]);
    }

    return $invoice;
}

it('befix ع5ع6ع8: cancel scopes allocations, parties the payables leg, reverses each movement at its warehouse/cost', function () {
    [$business, $owner, $whA, $whB] = befixBusiness();
    $invoice = befixPostedPurchase($business, $whA, $whB);

    $mine = Payment::factory()->create(['business_id' => $business->getKey(), 'payment_type' => Payment::TYPE_PAYMENT, 'party_type' => 'supplier', 'party_id' => $invoice->supplier_id]);
    $myAlloc = PaymentAllocation::create(['payment_id' => $mine->getKey(), 'allocatable_type' => 'purchase_invoice', 'allocatable_id' => (string) $invoice->getKey(), 'allocated_amount' => '50', 'status' => PaymentAllocation::STATUS_ACTIVE]);

    [$otherBusiness] = befixBusiness();
    $foreign = Payment::factory()->create(['business_id' => $otherBusiness->getKey()]);
    $foreignAlloc = PaymentAllocation::create(['payment_id' => $foreign->getKey(), 'allocatable_type' => 'purchase_invoice', 'allocatable_id' => (string) $invoice->getKey(), 'allocated_amount' => '50', 'status' => PaymentAllocation::STATUS_ACTIVE]);

    app(CancelPurchaseInvoiceAction::class)($business, $invoice, ['reason' => 'خطأ'], $owner);

    expect($myAlloc->fresh()->status)->toBe(PaymentAllocation::STATUS_REVERSED)
        ->and($foreignAlloc->fresh()->status)->toBe(PaymentAllocation::STATUS_ACTIVE);

    $reversal = JournalEntry::query()->where('business_id', $business->getKey())->where('source_type', 'purchase_invoice_reversal')->with('lines')->firstOrFail();
    $payables = AccountMappingResolver::accountFor($business, 'payables');
    $leg = $reversal->lines->firstWhere('gl_account_id', $payables->getKey());
    expect((int) $leg->party_id)->toBe((int) $invoice->supplier_id)
        ->and($leg->party_type)->toBe('supplier')
        ->and((string) $leg->debit)->toContain('200');

    $reversals = StockMovement::query()->where('source_type', 'purchase_invoice_reversal')->orderBy('warehouse_id')->get();
    expect($reversals)->toHaveCount(2);
    $byWarehouse = $reversals->keyBy('warehouse_id');
    expect((string) $byWarehouse[$whA->getKey()]->base_quantity)->toContain('-10')
        ->and((string) $byWarehouse[$whA->getKey()]->unit_cost)->toContain('10')
        ->and((string) $byWarehouse[$whB->getKey()]->base_quantity)->toContain('-5')
        ->and((string) $byWarehouse[$whB->getKey()]->unit_cost)->toContain('20');
});

it('befix ع7: cancel refuses supplier credit note', function () {
    [$business, $owner, $whA, $whB] = befixBusiness();
    $invoice = befixPostedPurchase($business, $whA, $whB);
    SupplierCredit::factory()->create([
        'business_id' => $business->getKey(), 'supplier_id' => $invoice->supplier_id,
        'purchase_invoice_id' => $invoice->getKey(), 'amount' => '20',
    ]);

    expect(fn () => app(CancelPurchaseInvoiceAction::class)($business, $invoice, ['reason' => 'x'], $owner))
        ->toThrow(ValidationException::class);
    expect($invoice->fresh()->status)->toBe(PurchaseInvoice::STATUS_POSTED);
});

it('befix ع9: transfer approval refuses reserved stock', function () {
    [$business, $owner, $whA, $whB] = befixBusiness();
    $product = createProduct(['business_id' => $business->getKey()]);
    StockBalance::factory()->create([
        'business_id' => $business->getKey(), 'warehouse_id' => $whA->getKey(),
        'product_id' => $product->getKey(), 'variant_key' => 0,
        'on_hand' => '10.000', 'reserved' => '8.000', 'average_cost' => '5.0000',
    ]);
    $transfer = StockTransfer::create([
        'business_id' => $business->getKey(), 'from_warehouse_id' => $whA->getKey(),
        'to_warehouse_id' => $whB->getKey(), 'transfer_number' => 'TR-BEFIX-1',
        'in_transit' => false, 'status' => StockTransfer::STATUS_PENDING_APPROVAL, 'created_by' => $owner->getKey(),
    ]);
    $transfer->lines()->create(['product_id' => $product->getKey(), 'quantity' => '5.000', 'unit_cost' => '5.0000']);

    // available = 10 - 8 = 2 < 5
    expect(fn () => app(ApproveStockTransferAction::class)($transfer, $owner))
        ->toThrow(ValidationException::class);
    expect($transfer->fresh()->status)->toBe(StockTransfer::STATUS_PENDING_APPROVAL);

    $transfer->lines()->update(['quantity' => '2.000']);
    $approved = app(ApproveStockTransferAction::class)($transfer->fresh(), $owner);
    expect($approved->status)->toBe(StockTransfer::STATUS_APPROVED)
        // ع10: approval posts no movements; dispatch does.
        ->and(StockMovement::query()->where('source_type', 'stock_transfer')->count())->toBe(0);
});

it('befix reports: screen rows capped with note, totals untouched', function () {
    [$business, $owner] = befixBusiness();
    $service = app(ReportService::class);
    // inventory_valuation rows = products; create cap+5 balances via products
    $product = createProduct(['business_id' => $business->getKey()]);
    $branchId = (int) DB::table('branches')->where('business_id', $business->getKey())->value('id');
    $now = now();
    $warehouses = [];
    for ($i = 0; $i < ReportService::MAX_SCREEN_ROWS + 5; $i++) {
        $warehouses[] = ['business_id' => $business->getKey(), 'branch_id' => $branchId, 'name' => 'WH-'.$i, 'warehouse_type' => 'sellable', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now];
    }
    foreach (array_chunk($warehouses, 250) as $chunk) {
        DB::table('warehouses')->insert($chunk);
    }
    $balances = DB::table('warehouses')->where('business_id', $business->getKey())->pluck('id')
        ->map(fn ($id) => ['business_id' => $business->getKey(), 'warehouse_id' => $id, 'product_id' => $product->getKey(), 'variant_id' => null, 'variant_key' => 0, 'on_hand' => '1.000', 'reserved' => '0.000', 'average_cost' => '2.0000', 'provisional_quantity' => '0.000', 'provisional_cost' => '0.0000', 'created_at' => $now, 'updated_at' => $now])->all();
    foreach (array_chunk($balances, 250) as $chunk) {
        DB::table('stock_balances')->insert($chunk);
    }

    $result = $service->run($business, 'inventory_valuation', '2026-12-01', '2026-12-31', null, $owner);
    expect(count($result['rows']))->toBe(ReportService::MAX_SCREEN_ROWS)
        ->and($result['rows_total'])->toBe(ReportService::MAX_SCREEN_ROWS + 7) // +2 setup warehouses
        ->and($result['rows_truncated'])->toBeTrue()
        ->and($result['note'])->not->toBeNull();

    $export = $service->run($business, 'inventory_valuation', '2026-12-01', '2026-12-31', null, $owner, null, false);
    expect(count($export['rows']))->toBe(ReportService::MAX_SCREEN_ROWS + 7);
});

it('befix م5: payment reversal matches cash legs by original movement and parties control leg', function () {
    [$business, $owner] = befixBusiness();
    $customer = Customer::factory()->create(['business_id' => $business->getKey()]);
    $bank = CashAccount::factory()->create(['business_id' => $business->getKey(), 'type' => CashAccount::TYPE_BANK, 'status' => CashAccount::STATUS_ACTIVE]);
    $instapay = CashAccount::factory()->create(['business_id' => $business->getKey(), 'type' => CashAccount::TYPE_INSTAPAY, 'status' => CashAccount::STATUS_ACTIVE]);
    $method = PaymentMethod::factory()->create(['business_id' => $business->getKey()]);

    $payment = Payment::factory()->create([
        'business_id' => $business->getKey(), 'payment_type' => Payment::TYPE_RECEIPT,
        'party_type' => 'customer', 'party_id' => $customer->getKey(), 'total_amount' => '200.0000', 'document_number' => 'PAY-BEFIX-9',
    ]);
    // Split order: bank first, instapay second — equal amounts.
    $payment->splits()->create(['payment_method_id' => $method->getKey(), 'cash_account_id' => $bank->getKey(), 'amount' => '100.0000']);
    $payment->splits()->create(['payment_method_id' => $method->getKey(), 'cash_account_id' => $instapay->getKey(), 'amount' => '100.0000']);

    $bankGl = AccountMappingResolver::accountFor($business, 'bank_account');
    $instapayGl = AccountMappingResolver::accountFor($business, 'instapay');
    $receivablesGl = AccountMappingResolver::accountFor($business, 'receivables');

    // Original journal deliberately lists instapay leg FIRST:
    // amount-only matching would reverse bank split out of instapay GL.
    $journal = JournalEntry::create([
        'business_id' => $business->getKey(), 'period_id' => befixPeriodId($business), 'source_type' => 'payment',
        'source_id' => $payment->getKey(), 'document_number' => $payment->document_number,
        'currency' => 'EGP', 'exchange_rate' => '1', 'status' => 'posted', 'created_by' => auth()->id(), 'payload_hash' => hash('sha256', uniqid()),
    ]);
    foreach ([[$instapayGl, '100', '0'], [$bankGl, '100', '0'], [$receivablesGl, '0', '200']] as [$gl, $d, $c]) {
        $journal->lines()->create(['gl_account_id' => $gl->getKey(), 'debit' => $d, 'credit' => $c, 'base_debit' => $d, 'base_credit' => $c, 'currency' => 'EGP']);
    }
    foreach ([$bank, $instapay] as $i => $account) {
        CashAccountMovement::factory()->create([
            'business_id' => $business->getKey(), 'cash_account_id' => $account->getKey(),
            'direction' => 'in', 'signed_amount' => '100.0000', 'source_type' => 'payment',
            'source_id' => (string) $payment->getKey(), 'posting_status' => 'posted', 'movement_number' => 'MOV-BEFIX-'.$i,
        ]);
    }

    $reversal = app(ReversePaymentAction::class)($business, $payment->fresh(), $owner);

    $reversalJournal = JournalEntry::query()->where('source_type', 'payment')->where('source_id', $reversal->getKey())->with('lines')->firstOrFail();
    $cashLegs = $reversalJournal->lines->filter(fn ($l) => (string) $l->credit !== '0.0000' && (int) $l->gl_account_id !== (int) $receivablesGl->getKey())->values();
    expect((int) $cashLegs[0]->gl_account_id)->toBe((int) $bankGl->getKey())
        ->and((int) $cashLegs[1]->gl_account_id)->toBe((int) $instapayGl->getKey());

    $control = $reversalJournal->lines->firstWhere('gl_account_id', $receivablesGl->getKey());
    // No allocations: control leg is customer_advances, partied.
    $advancesGl = AccountMappingResolver::accountFor($business, 'customer_advances');
    $control ??= $reversalJournal->lines->firstWhere('gl_account_id', $advancesGl->getKey());
    expect((int) $control->party_id)->toBe((int) $customer->getKey())
        ->and($control->party_type)->toBe('customer');

    // Original movements linked to same-account reversal movements.
    $originals = CashAccountMovement::query()
        ->where('source_id', (string) $payment->getKey())->get();
    foreach ($originals as $original) {
        $link = CashAccountMovement::find($original->reversal_id);
        expect($link)->not->toBeNull()
            ->and((int) $link->cash_account_id)->toBe((int) $original->cash_account_id);
    }
});

it('befix خ7: zero-total purchase draft refused at posting', function () {
    [$business, $owner, $whA] = befixBusiness();
    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);
    $product = createProduct(['business_id' => $business->getKey()]);
    $invoice = PurchaseInvoice::factory()->create([
        'business_id' => $business->getKey(), 'supplier_id' => $supplier->getKey(),
        'warehouse_id' => $whA->getKey(), 'status' => PurchaseInvoice::STATUS_DRAFT,
        'document_number' => 'PI-BEFIX-ZERO',
    ]);
    $invoice->lines()->create([
        'product_id' => $product->getKey(), 'unit_quantity' => '1', 'base_quantity' => '1', 'conversion_factor_snapshot' => '1',
        'unit_cost' => '0.0000', 'line_total' => '0.0000', 'cost_snapshot' => '0.0000',
    ]);

    expect(fn () => app(PostPurchaseInvoiceAction::class)($business, $invoice, 'befix-zero-key', $owner))
        ->toThrow(ValidationException::class);
    expect($invoice->fresh()->status)->toBe(PurchaseInvoice::STATUS_DRAFT);
});
