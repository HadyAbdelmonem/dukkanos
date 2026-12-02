<?php

declare(strict_types=1);

use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessSettings;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\CashAccountMovement;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Actions\ApplyStockCountAction;
use App\Modules\Inventory\Actions\CountStockCountAction;
use App\Modules\Inventory\Actions\CreateStockCountAction;
use App\Modules\Inventory\Actions\CreateStockTransferAction;
use App\Modules\Inventory\Actions\DispatchStockTransferAction;
use App\Modules\Inventory\Actions\PostOpeningStockAction;
use App\Modules\Inventory\Actions\RecordStockMovementAction;
use App\Modules\Inventory\Actions\ReviewStockCountAction;
use App\Modules\Inventory\Actions\SnapshotStockCountAction;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\StockCostCorrection;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\StockTransfer;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Parties\Models\Customer;
use App\Modules\Payments\Actions\RecordPaymentAction;
use App\Modules\Payments\Actions\SeedDefaultPaymentMethodsAction;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentMethod;
use App\Shared\Concurrency\DeadlockRetry;
use App\Shared\Concurrency\LockOrder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

/** @return array{0: Business, 1: User, 2: Warehouse} */
function concurrencyBusiness(): array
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

    return [$business, $owner, $warehouse];
}

function deadlockException(): QueryException
{
    return new QueryException(
        'mysql',
        'select 1',
        [],
        new Exception('Deadlock found when trying to get lock; try restarting transaction', 1213),
    );
}

it('sorts balance keys ascending (warehouse, product, variant) and dedupes', function (): void {
    $keys = LockOrder::stockBalanceKeys([
        [2, 5, null],
        [1, 9, 3],
        [1, 9, null],
        [2, 5, null],
        [1, 3, 7],
    ]);

    expect($keys)->toBe([
        [1, 3, 7],
        [1, 9, null],
        [1, 9, 3],
        [2, 5, null],
    ]);
});

it('retries a deadlock victim and succeeds on the second attempt', function (): void {
    $attempts = 0;

    $result = DeadlockRetry::run(function () use (&$attempts): string {
        $attempts++;

        if ($attempts < 3) {
            throw deadlockException();
        }

        return 'posted';
    });

    expect($result)->toBe('posted')
        ->and($attempts)->toBe(3);
});

it('gives up after three attempts', function (): void {
    $attempts = 0;

    DeadlockRetry::run(function () use (&$attempts): void {
        $attempts++;

        throw deadlockException();
    });
})->throws(QueryException::class);

it('never retries a non-deadlock error', function (): void {
    $attempts = 0;

    $rethrown = false;

    try {
        DeadlockRetry::run(function () use (&$attempts): void {
            $attempts++;

            throw ValidationException::withMessages(['lines' => 'nope']);
        });
    } catch (ValidationException) {
        $rethrown = true;
    }

    expect($rethrown)->toBeTrue()
        ->and($attempts)->toBe(1);
});

it('sells the last unit exactly once — the second issue is refused with no partial posting', function (): void {
    [$business, $owner, $warehouse] = concurrencyBusiness();
    $product = createProduct(['business_id' => $business->getKey()]);

    app(PostOpeningStockAction::class)($business, [[
        'warehouse_id' => (int) $warehouse->getKey(),
        'product_id' => (int) $product->getKey(),
        'quantity' => '1.000',
        'unit_cost' => '10.0000',
    ]], $owner);

    $move = function (string $quantity) use ($business, $warehouse, $product, $owner): StockMovement {
        return app(RecordStockMovementAction::class)($business, [
            'warehouse_id' => (int) $warehouse->getKey(),
            'product_id' => (int) $product->getKey(),
            'movement_type' => StockMovement::TYPE_SALE_ISSUE,
            'source_type' => 'sale_issue',
            'source_number' => 'SALE-1',
            'unit_quantity' => $quantity,
            'unit_cost' => '0.0000',
        ], $owner);
    };

    $move('-1.000');

    try {
        $move('-1.000');
    } catch (ValidationException $e) {
        expect($e->validator->errors()->first())->toContain('سالب');
    }

    expect(StockMovement::query()->where('business_id', $business->getKey())->where('movement_type', StockMovement::TYPE_SALE_ISSUE)->count())->toBe(1)
        ->and(StockBalance::balanceFor((int) $business->getKey(), (int) $warehouse->getKey(), (int) $product->getKey(), null)->on_hand)->toBe('0.000');
});

it('posts a multi-line opening with lines in reverse key order', function (): void {
    [$business, $owner, $warehouse] = concurrencyBusiness();
    $second = Warehouse::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $warehouse->branch_id,
    ]);

    $first = createProduct(['business_id' => $business->getKey()]);
    $secondProduct = createProduct(['business_id' => $business->getKey()]);

    // The second warehouse / second product first — the
    // locker must sort them before locking.
    $journal = app(PostOpeningStockAction::class)($business, [
        ['warehouse_id' => (int) $second->getKey(), 'product_id' => (int) $secondProduct->getKey(), 'quantity' => '5.000', 'unit_cost' => '40.0000'],
        ['warehouse_id' => (int) $warehouse->getKey(), 'product_id' => (int) $first->getKey(), 'quantity' => '10.000', 'unit_cost' => '25.0000'],
    ], $owner);

    expect($journal)->toBeInstanceOf(JournalEntry::class)
        ->and(StockBalance::balanceFor((int) $business->getKey(), (int) $warehouse->getKey(), (int) $first->getKey(), null)->on_hand)->toBe('10.000')
        ->and(StockBalance::balanceFor((int) $business->getKey(), (int) $second->getKey(), (int) $secondProduct->getKey(), null)->on_hand)->toBe('5.000');
});

it('applies a multi-line count with lines in reverse order', function (): void {
    [$business, $owner, $warehouse] = concurrencyBusiness();

    $first = createProduct(['business_id' => $business->getKey()]);
    $secondProduct = createProduct(['business_id' => $business->getKey()]);

    app(PostOpeningStockAction::class)($business, [
        ['warehouse_id' => (int) $warehouse->getKey(), 'product_id' => (int) $first->getKey(), 'quantity' => '10.000', 'unit_cost' => '25.0000'],
        ['warehouse_id' => (int) $warehouse->getKey(), 'product_id' => (int) $secondProduct->getKey(), 'quantity' => '10.000', 'unit_cost' => '40.0000'],
    ], $owner);

    $count = app(CreateStockCountAction::class)($business, [
        'warehouse_id' => (int) $warehouse->getKey(),
    ], $owner);

    app(SnapshotStockCountAction::class)($count, [], $owner);

    $lines = $count->fresh()->lines;

    // Count in reverse product order: the
    // second product first.
    foreach ($lines->sortByDesc('product_id') as $line) {
        app(CountStockCountAction::class)($count->fresh(), [
            (int) $line->getKey() => '12.000',
        ], $owner);
    }

    app(ReviewStockCountAction::class)($count->fresh(), $owner);
    app(ApplyStockCountAction::class)($count->fresh(), $owner);

    expect(StockBalance::balanceFor((int) $business->getKey(), (int) $warehouse->getKey(), (int) $first->getKey(), null)->on_hand)->toBe('12.000')
        ->and(StockBalance::balanceFor((int) $business->getKey(), (int) $warehouse->getKey(), (int) $secondProduct->getKey(), null)->on_hand)->toBe('12.000');
});

it('dispatches a transfer with lines in reverse order', function (): void {
    [$business, $owner, $source] = concurrencyBusiness();
    $destination = Warehouse::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $source->branch_id,
    ]);

    $first = createProduct(['business_id' => $business->getKey()]);
    $secondProduct = createProduct(['business_id' => $business->getKey()]);

    app(PostOpeningStockAction::class)($business, [
        ['warehouse_id' => (int) $source->getKey(), 'product_id' => (int) $first->getKey(), 'quantity' => '10.000', 'unit_cost' => '25.0000'],
        ['warehouse_id' => (int) $source->getKey(), 'product_id' => (int) $secondProduct->getKey(), 'quantity' => '10.000', 'unit_cost' => '40.0000'],
    ], $owner);

    $transfer = app(CreateStockTransferAction::class)($business, [
        'from_warehouse_id' => (int) $source->getKey(),
        'to_warehouse_id' => (int) $destination->getKey(),
        'in_transit' => false,
        'lines' => [
            ['product_id' => (int) $secondProduct->getKey(), 'quantity' => '4.000'],
            ['product_id' => (int) $first->getKey(), 'quantity' => '4.000'],
        ],
    ], $owner);

    $dispatched = app(DispatchStockTransferAction::class)($transfer, $owner);

    expect($dispatched->status)->toBe(StockTransfer::STATUS_COMPLETED)
        ->and(StockBalance::balanceFor((int) $business->getKey(), (int) $destination->getKey(), (int) $first->getKey(), null)->on_hand)->toBe('4.000')
        ->and(StockBalance::balanceFor((int) $business->getKey(), (int) $destination->getKey(), (int) $secondProduct->getKey(), null)->on_hand)->toBe('4.000');
});

it('derives the correction journal document from the receipt movement', function (): void {
    [$business, $owner, $warehouse] = concurrencyBusiness();

    BusinessSettings::query()->where('business_id', $business->getKey())->update([
        'negative_stock_allowed' => true,
    ]);
    $business = $business->fresh();

    $product = createProduct(['business_id' => $business->getKey()]);

    app(PostOpeningStockAction::class)($business, [[
        'warehouse_id' => (int) $warehouse->getKey(),
        'product_id' => (int) $product->getKey(),
        'quantity' => '10.000',
        'unit_cost' => '25.0000',
    ]], $owner);

    $move = function (string $type, string $quantity, string $cost) use ($business, $warehouse, $product, $owner): StockMovement {
        return app(RecordStockMovementAction::class)($business, [
            'warehouse_id' => (int) $warehouse->getKey(),
            'product_id' => (int) $product->getKey(),
            'movement_type' => $type,
            'source_type' => $type,
            'source_number' => 'TEST-1',
            'unit_quantity' => $quantity,
            'unit_cost' => $cost,
        ], $owner);
    };

    $move(StockMovement::TYPE_SALE_ISSUE, '-12.000', '0.0000');
    $receipt = $move(StockMovement::TYPE_PURCHASE_RECEIPT, '5.000', '30.0000');

    $correction = StockCostCorrection::query()
        ->where('business_id', $business->getKey())
        ->firstOrFail();

    $journal = JournalEntry::query()->findOrFail($correction->journal_entry_id);

    expect($journal->document_number)->toBe('CC-'.$receipt->getKey());
});

it('writes a payment movements in ascending account order even when the splits arrive reversed', function (): void {
    [$business, $owner] = concurrencyBusiness();

    app(SeedDefaultPaymentMethodsAction::class)($business);

    $cashbox = CashAccount::factory()->create(['business_id' => $business->getKey(), 'type' => CashAccount::TYPE_CASHBOX]);
    $instapay = CashAccount::factory()->create(['business_id' => $business->getKey(), 'type' => CashAccount::TYPE_INSTAPAY]);

    $cashMethod = PaymentMethod::query()->where('business_id', $business->getKey())->where('code', 'cash')->firstOrFail();
    $instapayMethod = PaymentMethod::query()->where('business_id', $business->getKey())->where('code', 'instapay')->firstOrFail();

    $customer = Customer::factory()->create(['business_id' => $business->getKey()]);

    // Splits submitted in REVERSE account order:
    // the higher-id account first.
    $first = $cashbox->getKey() < $instapay->getKey() ? $instapay : $cashbox;
    $second = $first === $instapay ? $cashbox : $instapay;

    app(RecordPaymentAction::class)($business, [
        'payment_type' => Payment::TYPE_RECEIPT,
        'party_type' => 'customer',
        'party_id' => (int) $customer->getKey(),
        'total_amount' => '300.0000',
    ], [
        ['payment_method_id' => (int) ($first === $instapay ? $instapayMethod : $cashMethod)->getKey(), 'cash_account_id' => (int) $first->getKey(), 'amount' => '100.0000', 'external_reference' => $first === $instapay ? 'INSTA-0001' : null],
        ['payment_method_id' => (int) ($second === $instapay ? $instapayMethod : $cashMethod)->getKey(), 'cash_account_id' => (int) $second->getKey(), 'amount' => '200.0000', 'external_reference' => $second === $instapay ? 'INSTA-0002' : null],
    ], [], 'conc-test-1', $owner);

    $movementAccounts = CashAccountMovement::query()
        ->where('business_id', $business->getKey())
        ->orderBy('id')
        ->pluck('cash_account_id')
        ->all();

    expect($movementAccounts)->toBe([
        (int) min((int) $cashbox->getKey(), (int) $instapay->getKey()),
        (int) max((int) $cashbox->getKey(), (int) $instapay->getKey()),
    ]);
});
