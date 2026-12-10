<?php

declare(strict_types=1);

use App\Modules\Business\Models\Branch;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\CashAccountMovement;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Parties\Models\Customer;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Purchasing\Models\PurchaseReturn;
use App\Modules\Sales\Models\SalesReturn;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;

uses(RefreshDatabase::class);

use function Pest\Laravel\get;

/**
 * Fix v2 regression tests (items 1, 2, 9, 10). Each test here
 * failed before its fix: guests got 500s from the three
 * unprotected modules, the cash accounts index crashed on
 * SQLite's float SUM(), and bad identifiers 500ed instead of
 * 404ing. Item 2's render failure is covered by the Vitest
 * suite (resources/js/__tests__/ReturnShow.test.ts); the prop
 * shape asserted here is the contract that page consumes —
 * Eloquent serializes relations snake_case
 * (quarantine_warehouse), never camelCase.
 */

// Item 1: Consignment / Installments / Projects had no
// auth/two-factor/tenant middleware group.
it('redirects guests to login for consignment, installments and projects', function (): void {
    foreach (['consignment', 'installments', 'projects'] as $module) {
        get("/businesses/1/{$module}")->assertRedirect('/login');
    }
});

// Item 2: the show props carry snake_case relation keys, with
// null (not a missing key) when there is no quarantine
// warehouse / applied invoice / refund / exchange invoice.
it('sends snake_case null relations on the sales return show page', function (): void {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $customer = Customer::factory()->create(['business_id' => $business->getKey()]);
    $branch = Branch::factory()->create(['business_id' => $business->getKey()]);
    $warehouse = Warehouse::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $branch->getKey(),
    ]);
    $salesReturn = SalesReturn::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => null,
        'customer_id' => $customer->getKey(),
        'warehouse_id' => $warehouse->getKey(),
        'quarantine_warehouse_id' => null,
        'created_by' => $owner->getKey(),
    ]);

    get("/businesses/{$business->getKey()}/sales/returns/{$salesReturn->getKey()}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Business/Sales/SalesReturnShow')
            ->where('salesReturn.quarantine_warehouse', null)
            ->where('salesReturn.applied_to_invoice', null)
            ->where('salesReturn.refund_payment', null)
            ->where('salesReturn.exchange_invoice', null)
            ->missing('salesReturn.quarantineWarehouse'));
});

it('sends snake_case null relations on the purchase return show page', function (): void {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);
    $branch = Branch::factory()->create(['business_id' => $business->getKey()]);
    $warehouse = Warehouse::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $branch->getKey(),
    ]);
    $purchaseReturn = PurchaseReturn::factory()->create([
        'business_id' => $business->getKey(),
        'purchase_invoice_id' => null,
        'supplier_id' => $supplier->getKey(),
        'warehouse_id' => $warehouse->getKey(),
        'quarantine_warehouse_id' => null,
        'created_by' => $owner->getKey(),
    ]);

    get("/businesses/{$business->getKey()}/purchasing/returns/{$purchaseReturn->getKey()}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Business/Purchasing/ReturnShow')
            ->where('purchaseReturn.quarantine_warehouse', null)
            ->missing('purchaseReturn.quarantineWarehouse'));
});

// Item 9: SQLite returns a float for SUM(signed_amount);
// BigDecimal::of() rejects floats, so the index 500ed as soon
// as an account had a movement in the period.
it('renders the cash accounts index with period movements on SQLite', function (): void {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $account = CashAccount::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => null,
    ]);

    CashAccountMovement::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => null,
        'cash_account_id' => $account->getKey(),
        'movement_number' => 'MOV-V2-IN',
        'direction' => CashAccountMovement::DIRECTION_IN,
        'signed_amount' => '114.5000',
        'transaction_at' => now(),
        'recorded_at' => now(),
        'created_by' => $owner->getKey(),
    ]);
    CashAccountMovement::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => null,
        'cash_account_id' => $account->getKey(),
        'movement_number' => 'MOV-V2-OUT',
        'direction' => CashAccountMovement::DIRECTION_OUT,
        'signed_amount' => '-50.2500',
        'transaction_at' => now(),
        'recorded_at' => now(),
        'created_by' => $owner->getKey(),
    ]);

    get("/businesses/{$business->getKey()}/cash-accounts")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('accounts.data', function (Collection $rows) use ($account): bool {
                $row = collect($rows->all())->firstWhere('id', $account->getKey());
                expect($row)->not->toBeNull()
                    ->and($row['period_inflows'])->toBe('114.5000')
                    ->and($row['period_outflows'])->toBe('50.2500');

                return true;
            }));
});

// Item 10: bad identifiers 404 instead of 500.
it('404s a non-period VAT return identifier', function (): void {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);

    get("/businesses/{$business->getKey()}/vat-returns/not-a-period")->assertNotFound();
    get("/businesses/{$business->getKey()}/vat-returns/2026-13")->assertNotFound();
    get("/businesses/{$business->getKey()}/vat-returns/2026-02-31")->assertNotFound();
});

it('404s a non-numeric cash session identifier', function (): void {
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $account = CashAccount::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => null,
    ]);

    get("/businesses/{$business->getKey()}/cash-accounts/{$account->getKey()}/sessions/abc")
        ->assertNotFound();
    get("/businesses/{$business->getKey()}/cash-accounts/{$account->getKey()}/sessions/abc/close")
        ->assertNotFound();
});
