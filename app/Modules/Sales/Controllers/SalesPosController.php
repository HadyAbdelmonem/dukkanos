<?php

declare(strict_types=1);

namespace App\Modules\Sales\Controllers;

use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Catalog\Models\CableRoll;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductUnit;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Catalog\Support\CatalogSearchService;
use App\Modules\Catalog\Support\ScaleBarcodeException;
use App\Modules\Catalog\Support\ScaleBarcodeParser;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Parties\Actions\EnsureWalkInCustomerAction;
use App\Modules\Parties\Models\Customer;
use App\Modules\Payments\Models\PaymentMethod;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Services\SalesPricingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The POS screen (F8.2): one page for the
 * whole sale — scan/search, cart, held
 * carts, customer, checkout. The screen
 * data is the drafts (held carts), the
 * customers, the warehouses, the cash
 * accounts and the payment methods; the
 * product lookup and the scale-barcode
 * parse are JSON endpoints the screen
 * calls as the cashier scans (a failed /
 * unknown scan returns 422 and adds
 * nothing).
 */
final class SalesPosController
{
    use ResolvesBusiness;

    public function index(int $business, Request $request): Response
    {
        $businessModel = self::accessibleBusiness($business);

        Gate::authorize('viewAny', [SalesInvoice::class, $businessModel]);

        $businessId = (int) $businessModel->getKey();

        $activeCartId = $request->query('cart') !== null && is_numeric($request->query('cart'))
            ? (int) $request->query('cart')
            : null;

        $drafts = SalesInvoice::query()
            ->where('business_id', $businessId)
            ->where('status', SalesInvoice::STATUS_DRAFT)
            ->with(['customer:id,name,code,is_walk_in', 'lines.product:id,name_ar,name_en,sku', 'lines.variant:id,name', 'lines.unit:id,name_ar,name_en'])
            ->orderByDesc('id')
            ->limit(20)
            ->get();

        $activeCart = $activeCartId !== null
            ? $drafts->firstWhere('id', $activeCartId)
            : null;

        return Inertia::render('Business/Sales/Pos', [
            'business' => ['id' => $businessId, 'name' => $businessModel->name],
            // A new POS cart starts from the business VAT default.
            'defaultTaxInclusive' => (bool) ($businessModel->settings->tax_inclusive ?? false),
            'customers' => Customer::query()
                ->where('business_id', $businessId)
                ->where('status', Customer::STATUS_ACTIVE)
                ->orderBy('name')
                ->get(['id', 'name', 'code', 'phone', 'is_walk_in'])
                ->all(),
            'walkInCustomer' => app(EnsureWalkInCustomerAction::class)($businessModel),
            'warehouses' => $businessModel->warehouses()->orderBy('id')->get(['id', 'name'])->all(),
            'branches' => $businessModel->branches()->orderBy('id')->get(['id', 'name_ar', 'name_en'])->all(),
            'cashAccounts' => CashAccount::query()
                ->where('business_id', $businessId)
                ->where('status', CashAccount::STATUS_ACTIVE)
                ->orderBy('name_ar')
                ->get(['id', 'name_ar', 'name_en', 'type', 'branch_id'])
                ->all(),
            'paymentMethods' => PaymentMethod::query()
                ->where('business_id', $businessId)
                ->where('is_active', true)
                ->orderBy('code')
                ->get(['id', 'code', 'name_ar', 'name_en', 'requires_reference', 'split_eligible', 'is_manual_entry'])
                ->all(),
            'heldCarts' => $drafts,
            'activeCart' => $activeCart,
            'salespeople' => BusinessMember::query()
                ->where('business_id', $businessId)
                ->where('status', BusinessMember::STATUS_ACTIVE)
                ->with('user:id,name')
                ->orderBy('id')
                ->get()
                ->map(fn (BusinessMember $member): array => [
                    'id' => (int) $member->user_id,
                    'name' => $member->user !== null ? $member->user->name : '',
                ])
                ->all(),
            'canEditPrice' => request()->user() !== null
                && app(PermissionService::class)->userCan(request()->user(), $businessModel, 'sales.edit_price'),
            'canManage' => Gate::allows('create', [SalesInvoice::class, $businessModel]),
        ]);
    }

    /**
     * The POS product lookup: barcode, SKU,
     * supplier code, or Arabic text (F3.4).
     * Each result carries its units, variants
     * and on-hand in the selected warehouse
     * so the cashier picks the right unit and
     * sees availability before adding.
     */
    public function lookup(int $business, Request $request): JsonResponse
    {
        $businessModel = self::accessibleBusiness($business);

        Gate::authorize('viewAny', [SalesInvoice::class, $businessModel]);

        $query = trim((string) $request->query('q', ''));
        $warehouseId = $request->query('warehouse_id') !== null && is_numeric($request->query('warehouse_id'))
            ? (int) $request->query('warehouse_id')
            : null;

        if ($query === '') {
            return response()->json(['products' => []]);
        }

        $results = app(CatalogSearchService::class)->search($businessModel, $query, 15);
        $pricing = app(SalesPricingService::class);

        $products = $results->getCollection()->map(function (Product $product) use ($businessModel, $warehouseId, $pricing): array {
            $product->loadMissing(['productUnits.unit:id,name_ar,name_en', 'variants:id,product_id,name']);

            $onHand = null;

            if ($warehouseId !== null) {
                $balance = StockBalance::query()
                    ->where('business_id', $businessModel->getKey())
                    ->where('warehouse_id', $warehouseId)
                    ->where('product_id', $product->getKey())
                    ->where('variant_key', 0)
                    ->first();

                $onHand = $balance !== null ? (string) $balance->on_hand : '0.000';
            }

            // The base-unit price from the
            // applicable price list and the
            // on-hand as `available_qty` — the
            // same shape as the invoice form's
            // product lookup, so the cart can
            // show the price and the
            // availability before the preview.
            $base = $pricing->baseUnitPrice($businessModel, $product);

            return [
                'id' => $product->getKey(),
                'name_ar' => $product->name_ar,
                'name_en' => $product->name_en,
                'sku' => $product->sku,
                'barcode' => $product->barcode,
                'status' => $product->status,
                'on_hand' => $onHand,
                'available_qty' => $onHand,
                'unit_price' => $base['unit_price'],
                'unit_id' => $base['unit_id'],
                'unit_name' => $base['unit_name'],
                'units' => $product->productUnits->map(fn ($productUnit): array => [
                    'unit_id' => (int) $productUnit->unit_id,
                    'name_ar' => $productUnit->unit !== null ? $productUnit->unit->name_ar : null,
                    'name_en' => $productUnit->unit !== null ? $productUnit->unit->name_en : null,
                    'conversion_factor' => (string) $productUnit->conversion_factor,
                    'unit_role' => $productUnit->unit_role,
                ])->all(),
                'variants' => $product->variants->map(fn (ProductVariant $variant): array => [
                    'id' => $variant->getKey(),
                    'name' => $variant->name,
                ])->all(),
            ];
        })->all();

        return response()->json(['products' => $products]);
    }

    /**
     * The POS scale-barcode parse (F3.10):
     * a weighed item's barcode resolves to
     * its product + quantity + line total.
     * An unparseable barcode is a 422 — the
     * cart is untouched.
     */
    public function parseScaleBarcode(int $business, Request $request): JsonResponse
    {
        $businessModel = self::accessibleBusiness($business);

        Gate::authorize('viewAny', [SalesInvoice::class, $businessModel]);

        $barcode = trim((string) $request->query('barcode', ''));

        if ($barcode === '' || mb_strlen($barcode) > 32) {
            return response()->json(['message' => trans('sales.scan_error')], 422);
        }

        try {
            $result = app(ScaleBarcodeParser::class)->parse($businessModel, $barcode);
        } catch (ScaleBarcodeException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
            ], 422);
        }

        // The base unit travels with the parse
        // so the POS can add the weighed line
        // without a second lookup.
        $baseUnit = $result->product->productUnits()
            ->where('unit_role', ProductUnit::ROLE_BASE)
            ->with('unit:id,name_ar,name_en')
            ->first();

        return response()->json([
            'product_id' => $result->product->getKey(),
            'product_name' => $result->product->name_ar,
            'product_name_en' => $result->product->name_en,
            'item_code' => $result->itemCode,
            'value_field' => $result->valueField,
            'value' => $result->value,
            'quantity' => $result->quantity,
            'line_total' => $result->lineTotal,
            'unit_id' => $baseUnit !== null ? (int) $baseUnit->unit_id : null,
            'unit_name' => $baseUnit !== null && $baseUnit->unit !== null ? $baseUnit->unit->name_ar : null,
            'unit_name_en' => $baseUnit !== null && $baseUnit->unit !== null ? $baseUnit->unit->name_en : null,
        ]);
    }

    /**
     * The cuttable cable rolls for one
     * product (F8.3): the standalone form's
     * per-line roll picker. Only rolls that
     * can be cut (available / opened with
     * length left) — the resolver still
     * re-checks status, length and warehouse
     * at create/update time. A GET: it
     * writes nothing.
     */
    public function cableRolls(int $business, Request $request): JsonResponse
    {
        $businessModel = self::accessibleBusiness($business);

        Gate::authorize('viewAny', [SalesInvoice::class, $businessModel]);

        $productId = $request->query('product_id') !== null && is_numeric($request->query('product_id'))
            ? (int) $request->query('product_id')
            : 0;
        $warehouseId = $request->query('warehouse_id') !== null && is_numeric($request->query('warehouse_id'))
            ? (int) $request->query('warehouse_id')
            : null;

        if ($productId === 0) {
            return response()->json(['rolls' => []]);
        }

        $rolls = CableRoll::query()
            ->where('business_id', $businessModel->getKey())
            ->where('product_id', $productId)
            ->when($warehouseId !== null, fn ($query) => $query->where('warehouse_id', $warehouseId))
            ->whereIn('status', [CableRoll::STATUS_AVAILABLE, CableRoll::STATUS_OPENED])
            ->where('remaining_length_m', '>', 0)
            ->orderBy('id')
            ->get(['id', 'roll_code', 'remaining_length_m', 'warehouse_id'])
            ->map(fn (CableRoll $roll): array => [
                'id' => (int) $roll->getKey(),
                'roll_code' => $roll->roll_code,
                'remaining_length_m' => (string) $roll->remaining_length_m,
                'warehouse_id' => (int) $roll->warehouse_id,
            ])
            ->all();

        return response()->json(['rolls' => $rolls]);
    }
}
