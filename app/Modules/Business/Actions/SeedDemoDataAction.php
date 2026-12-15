<?php

declare(strict_types=1);

namespace App\Modules\Business\Actions;

use App\Actions\Action;
use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Catalog\Actions\CreateCableRollAction;
use App\Modules\Catalog\Actions\CreateCategoryAction;
use App\Modules\Catalog\Actions\CreateProductAction;
use App\Modules\Catalog\Actions\CreateUnitAction;
use App\Modules\Catalog\Actions\SetProductPriceAction;
use App\Modules\Catalog\Actions\SetProductUnitAction;
use App\Modules\Catalog\Models\PriceList;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\TaxRate;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Actions\CreateWarehouseAction;
use App\Modules\Inventory\Actions\RecordStockMovementAction;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Parties\Actions\CreateCustomerAction;
use App\Modules\Parties\Actions\CreateSupplierAction;
use App\Modules\Payments\Actions\SeedDefaultPaymentMethodsAction;
use App\Modules\Payments\Models\PaymentMethod;
use App\Modules\Purchasing\Actions\CreatePurchaseInvoiceAction;
use App\Modules\Purchasing\Actions\PostPurchaseInvoiceAction;
use App\Modules\Sales\Actions\CheckoutSaleAction;
use App\Modules\Sales\Actions\CreateSalesInvoiceAction;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Demo-data seeder (F12.7, E12.6). Fills a SANDBOX business with a small
 * training dataset through the same Actions the controllers use, so the
 * demo sale posts real journals, stock movements, and a real payment.
 *
 * Guards: the business MUST be a sandbox (a live business is refused),
 * and a business that already has products is refused — seeding twice
 * would duplicate the demo catalog. There is no reset button: to start
 * training over, delete the sandbox business and create a fresh one.
 */
final class SeedDemoDataAction extends Action
{
    /**
     * The cable (DEMO-001) is sold by the metre, cut from a roll —
     * the shop's real scenario; the rest are pieces.
     *
     * @var list<array{name_ar: string, sku: string, price: string, cost: string, on_hand: string, by_metre?: bool}>
     */
    private const PRODUCTS = [
        ['name_ar' => 'سلك نحاس 1.5 مم', 'sku' => 'DEMO-001', 'price' => '45.0000', 'cost' => '27.0000', 'on_hand' => '100.000', 'by_metre' => true],
        ['name_ar' => 'مفتاح كهرباء 16 أمبير', 'sku' => 'DEMO-002', 'price' => '25.0000', 'cost' => '15.0000', 'on_hand' => '80.000'],
        ['name_ar' => 'لمبة LED 9 واط', 'sku' => 'DEMO-003', 'price' => '35.0000', 'cost' => '21.0000', 'on_hand' => '120.000'],
        ['name_ar' => 'فيشة ثلاثية', 'sku' => 'DEMO-004', 'price' => '15.0000', 'cost' => '9.0000', 'on_hand' => '200.000'],
        ['name_ar' => 'قاطع كهرباء 32 أمبير', 'sku' => 'DEMO-005', 'price' => '120.0000', 'cost' => '72.0000', 'on_hand' => '40.000'],
    ];

    protected function handle(mixed ...$args): mixed
    {
        /** @var Business $business */
        /** @var User $actor */
        [$business, $actor] = $args;
        $businessId = (int) $business->getKey();

        if (! $business->is_sandbox) {
            throw ValidationException::withMessages([
                'business' => trans('onboarding.demo_live_refused'),
            ]);
        }

        if (Product::query()->where('business_id', $businessId)->exists()) {
            throw ValidationException::withMessages([
                'business' => trans('onboarding.demo_already_seeded'),
            ]);
        }

        // Foundation: chart, mappings, fiscal-year periods (2026).
        app(SeedDefaultChartOfAccountsAction::class)($business, $actor);
        app(SeedDefaultAccountMappingsAction::class)($business, $actor);
        app(GenerateFiscalYearPeriodsAction::class)($business, 2026, $actor);

        // Payment methods are seeded by CreateBusinessAction on the
        // HTTP path, but a factory-built sandbox has none — the seeder
        // is firstOrCreate-based, so calling it again is a no-op.
        app(SeedDefaultPaymentMethodsAction::class)($business);

        TaxRate::create([
            'business_id' => $businessId,
            'name' => 'ضريبة 14%',
            'rate' => '14',
            'effective_from' => '2026-01-01',
            'effective_to' => null,
        ]);

        $branch = app(CreateBranchAction::class)($business, [
            'name_ar' => 'الفرع الرئيسي',
            'name_en' => 'Main branch',
        ], $actor);

        $warehouse = app(CreateWarehouseAction::class)($business, [
            'name' => 'المخزن الرئيسي',
            'branch_id' => (int) $branch->getKey(),
        ], $actor);

        $category = app(CreateCategoryAction::class)($business, [
            'name_ar' => 'أدوات كهربائية',
            'name_en' => 'Electrical tools',
        ], $actor);

        $unit = app(CreateUnitAction::class)($business, [
            'name_ar' => 'قطعة',
            'name_en' => 'Piece',
            'symbol' => 'قطعة',
            'precision' => 0,
        ], $actor);

        // Cable is cut and sold by the metre (3 decimals).
        $metre = app(CreateUnitAction::class)($business, [
            'name_ar' => 'متر',
            'name_en' => 'Metre',
            'symbol' => 'م',
            'precision' => 3,
        ], $actor);

        $retail = PriceList::query()
            ->where('business_id', $businessId)
            ->where('name', 'Retail')
            ->firstOrFail();

        $products = [];
        foreach (self::PRODUCTS as $item) {
            $product = app(CreateProductAction::class)($business, [
                'category_id' => (int) $category->getKey(),
                'name_ar' => $item['name_ar'],
                'sku' => $item['sku'],
                'tax_class' => 'standard',
            ], $actor);

            $productUnit = ($item['by_metre'] ?? false) ? $metre : $unit;

            // The first assignment is the base unit by construction.
            app(SetProductUnitAction::class)($product, [
                'unit_id' => (int) $productUnit->getKey(),
            ], $actor);

            app(SetProductPriceAction::class)($product, [
                'unit_id' => (int) $productUnit->getKey(),
                'price_list_id' => (int) $retail->getKey(),
                'price' => $item['price'],
            ], $actor);

            app(RecordStockMovementAction::class)($business, [
                'warehouse_id' => (int) $warehouse->getKey(),
                'product_id' => (int) $product->getKey(),
                'movement_type' => StockMovement::TYPE_PURCHASE_RECEIPT,
                'source_type' => 'demo_seed',
                'source_number' => 'DEMO-0001',
                'unit_quantity' => $item['on_hand'],
                'unit_cost' => $item['cost'],
            ], $actor);

            $products[] = $product;
        }

        $customerOne = app(CreateCustomerAction::class)($business, [
            'name' => 'عميل تجريبي ١',
            'phone' => '01000000001',
        ], [], [], $actor);

        $customerTwo = app(CreateCustomerAction::class)($business, [
            'name' => 'عميل تجريبي ٢',
            'phone' => '01000000002',
        ], [], [], $actor);

        $supplier = app(CreateSupplierAction::class)($business, [
            'name' => 'مورد تجريبي',
            'phone' => '01000000003',
        ], [], [], $actor);

        // The physical roll the demo cable is cut from: 100 m at
        // 27.00/m, matching the opening stock seeded above.
        $roll = app(CreateCableRollAction::class)($business, $products[0], [
            'original_length_m' => '100.000',
            'total_cost' => '2700.0000',
            'supplier_id' => (int) $supplier->getKey(),
            'warehouse_id' => (int) $warehouse->getKey(),
        ], $actor);

        // One posted purchase in metres, so the trainee sees the
        // purchasing side of the cable scenario too: 50.500 m.
        $purchase = app(CreatePurchaseInvoiceAction::class)($business, [
            'supplier_id' => (int) $supplier->getKey(),
            'warehouse_id' => (int) $warehouse->getKey(),
            'lines' => [[
                'product_id' => (int) $products[0]->getKey(),
                'unit_id' => (int) $metre->getKey(),
                'unit_quantity' => '50.500',
                'unit_cost' => '27.0000',
            ]],
        ], $actor);

        app(PostPurchaseInvoiceAction::class)(
            $business,
            $purchase->fresh(),
            'demo-seed-purchase-'.$purchase->getKey(),
            $actor,
        );

        $cashbox = app(CreateCashAccountAction::class)($business, [
            'name_ar' => 'الصندوق الرئيسي',
            'name_en' => 'Main cashbox',
            'type' => CashAccount::TYPE_CASHBOX,
            'opening_balance' => '5000.0000',
        ], [], $actor);

        app(CreateCashAccountAction::class)($business, [
            'name_ar' => 'الحساب البنكي التجريبي',
            'name_en' => 'Demo bank account',
            'type' => CashAccount::TYPE_BANK,
            'opening_balance' => '20000.0000',
        ], [], $actor);

        $cashMethod = PaymentMethod::query()
            ->where('business_id', $businessId)
            ->where('code', 'cash')
            ->firstOrFail();

        // One posted sale, so the trainee sees real reports: 2.500 m of
        // cable cut from the roll at 45.00/m + 1 LED lamp at 35.00,
        // standard 14% tax.
        $posted = app(CreateSalesInvoiceAction::class)($business, [
            'customer_id' => (int) $customerOne->getKey(),
            'warehouse_id' => (int) $warehouse->getKey(),
            'lines' => [
                [
                    'product_id' => (int) $products[0]->getKey(),
                    'unit_id' => (int) $metre->getKey(),
                    'unit_quantity' => '2.500',
                    'cable_roll_id' => (int) $roll->getKey(),
                ],
                [
                    'product_id' => (int) $products[2]->getKey(),
                    'unit_id' => (int) $unit->getKey(),
                    'unit_quantity' => '1',
                ],
            ],
        ], $actor);

        app(CheckoutSaleAction::class)($business, $posted, [
            'idempotency_key' => (string) Str::uuid(),
            'splits' => [[
                'payment_method_id' => (int) $cashMethod->getKey(),
                'cash_account_id' => (int) $cashbox->getKey(),
                'amount' => (string) $posted->fresh()->total_amount,
            ]],
        ], $actor);

        // One draft left for the trainee to post themselves.
        app(CreateSalesInvoiceAction::class)($business, [
            'customer_id' => (int) $customerTwo->getKey(),
            'warehouse_id' => (int) $warehouse->getKey(),
            'lines' => [[
                'product_id' => (int) $products[1]->getKey(),
                'unit_id' => (int) $unit->getKey(),
                'unit_quantity' => '3',
            ]],
        ], $actor);

        return null;
    }
}
