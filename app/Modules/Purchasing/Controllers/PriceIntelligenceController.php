<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Controllers;

use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Actions\SetProductPriceAction;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductPrice;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Purchasing\Models\SupplierPrice;
use App\Modules\Purchasing\Services\PurchasePriceIntelligenceService;
use App\Shared\Dates\DisplayDate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Supplier price intelligence (F7.6):
 * the read endpoint the invoice form
 * calls per line, the comparison report
 * (+ CSV), and the "update the selling
 * price to keep the target margin"
 * action from the cost-changed prompt.
 * All reads are tenant-scoped and gated
 * on `purchase.view`.
 */
final class PriceIntelligenceController
{
    use ResolvesBusiness;

    public function __construct(
        private readonly PurchasePriceIntelligenceService $intelligence,
    ) {}

    public function show(int $business, Request $request): JsonResponse
    {
        $businessModel = self::accessibleBusiness($business);

        Gate::authorize('viewAny', [PurchaseInvoice::class, $businessModel]);

        $productId = (int) $request->query('product_id', 0);
        $variantId = is_numeric($request->query('variant_id')) ? (int) $request->query('variant_id') : null;
        $supplierId = is_numeric($request->query('supplier_id')) ? (int) $request->query('supplier_id') : null;

        $product = Product::query()
            ->where('business_id', $businessModel->getKey())
            ->findOrFail($productId);

        $summary = $this->intelligence->summary($businessModel, $product->getKey(), $variantId, $supplierId);

        $newCost = is_numeric($request->query('cost')) ? (string) $request->query('cost') : null;
        $lastCost = $summary['last_from_supplier']['cost'] ?? $summary['last_from_any']['cost'] ?? null;
        $change = $newCost !== null ? $this->intelligence->changePercent($newCost, $lastCost) : null;

        return response()->json([
            'summary' => $summary,
            'change_percent' => $change,
            'flagged' => $this->intelligence->isFlagged($businessModel, $change),
        ]);
    }

    public function report(int $business, Request $request): Response
    {
        $businessModel = self::accessibleBusiness($business);

        Gate::authorize('viewAny', [PurchaseInvoice::class, $businessModel]);

        $rows = $this->comparisonRows($businessModel, $request);

        return Inertia::render('Business/Purchasing/PriceComparison', [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'rows' => $rows,
            'products' => Product::query()
                ->where('business_id', $businessModel->getKey())
                ->orderBy('name_ar')
                ->get(['id', 'name_ar', 'sku'])
                ->all(),
            'categories' => Category::query()
                ->where('business_id', $businessModel->getKey())
                ->orderBy('name_ar')
                ->get(['id', 'name_ar'])
                ->all(),
            'suppliers' => Supplier::query()
                ->where('business_id', $businessModel->getKey())
                ->orderBy('name')
                ->get(['id', 'name'])
                ->all(),
            'filters' => [
                'product_id' => $request->query('product_id'),
                'category_id' => $request->query('category_id'),
                'supplier_id' => $request->query('supplier_id'),
                'search' => $request->query('search'),
            ],
        ]);
    }

    public function export(int $business, Request $request): StreamedResponse
    {
        $businessModel = self::accessibleBusiness($business);

        Gate::authorize('viewAny', [PurchaseInvoice::class, $businessModel]);

        $rows = $this->comparisonRows($businessModel, $request);
        $filename = 'price-comparison-'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($rows): void {
            $handle = fopen('php://output', 'w');

            if ($handle === false) {
                return;
            }

            fputcsv($handle, ['product', 'sku', 'last_from_supplier', 'last_from_any', 'lowest_12m', 'average_cost', 'lowest_verified_quote', 'last_from_supplier_date', 'last_from_any_date']);

            foreach ($rows as $row) {
                fputcsv($handle, [
                    $row['product_name'],
                    $row['sku'],
                    $row['last_from_supplier']['cost'] ?? '',
                    $row['last_from_any']['cost'] ?? '',
                    $row['lowest_12m'] ?? '',
                    $row['average_cost'] ?? '',
                    $row['lowest_verified_quote'] ?? '',
                    DisplayDate::date($row['last_from_supplier']['date'] ?? '') ?? '',
                    DisplayDate::date($row['last_from_any']['date'] ?? '') ?? '',
                ]);
            }

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    public function updateSellingPrice(int $business, int $invoice, Request $request): RedirectResponse
    {
        $businessModel = self::accessibleBusiness($business);

        $invoiceModel = PurchaseInvoice::query()
            ->where('business_id', $businessModel->getKey())
            ->findOrFail($invoice);

        Gate::authorize('view', $invoiceModel);

        $productId = (int) $request->input('product_id', 0);
        $variantId = is_numeric($request->input('variant_id')) ? (int) $request->input('variant_id') : null;
        $price = (string) $request->input('price', '');

        $product = Product::query()
            ->where('business_id', $businessModel->getKey())
            ->findOrFail($productId);

        Gate::authorize('create', [ProductPrice::class, $businessModel]);

        $suggestion = $this->intelligence->suggestedSellingPrice(
            $businessModel, $product->getKey(), $variantId, (string) $invoiceModel->lines()->where('product_id', $product->getKey())->firstOrFail()->cost_snapshot,
        );

        if ($suggestion['price_list_id'] === null || $suggestion['base_unit_id'] === null || $price === '' || $price !== $suggestion['price']) {
            abort(422, __('purchasing.price_suggestion_stale'));
        }

        app(SetProductPriceAction::class)($product, [
            'variant_id' => $variantId,
            'unit_id' => $suggestion['base_unit_id'],
            'price_list_id' => $suggestion['price_list_id'],
            'price' => $price,
            'reason' => __('purchasing.price_suggestion_reason', ['document' => $invoiceModel->document_number]),
        ], $request->user());

        return redirect()
            ->route('businesses.purchasing.invoices.show', [
                'business' => $businessModel->getKey(),
                'invoice' => $invoiceModel->getKey(),
            ])
            ->with('success', __('pricing.price_saved'));
    }

    /**
     * @return list<array{product_id: int, product_name: string, sku: string, last_from_supplier: array{cost: string, date: string, currency: string, document_number: string}|null, last_from_any: array{cost: string, date: string, currency: string, document_number: string}|null, lowest_12m: string|null, average_cost: string|null, lowest_verified_quote: string|null}>
     */
    private function comparisonRows(Business $business, Request $request): array
    {
        $supplierId = is_numeric($request->query('supplier_id')) ? (int) $request->query('supplier_id') : null;
        $search = trim((string) $request->query('search', ''));

        $query = Product::query()
            ->where('business_id', $business->getKey())
            ->when(is_numeric($request->query('product_id')), fn ($q) => $q->where('id', (int) $request->query('product_id')))
            ->when(is_numeric($request->query('category_id')), fn ($q) => $q->where('category_id', (int) $request->query('category_id')))
            ->when($search !== '', fn ($q) => $q->where(fn ($inner) => $inner
                ->where('name_ar', 'like', '%'.$search.'%')
                ->orWhere('sku', 'like', '%'.$search.'%')
                ->orWhere('barcode', 'like', '%'.$search.'%')))
            ->orderBy('name_ar');

        $rows = [];

        foreach ($query->get(['id', 'name_ar', 'sku']) as $product) {
            // With a supplier chosen, last_from_supplier is
            // that supplier's last price (and the verified
            // quote is scoped to them too); without one it
            // stays null and the column shows a dash.
            $summary = $this->intelligence->summary($business, (int) $product->getKey(), null, $supplierId);

            $lowestQuote = SupplierPrice::query()
                ->where('business_id', $business->getKey())
                ->where('product_id', $product->getKey())
                ->where('verified', true)
                ->when($supplierId !== null, fn ($q) => $q->where('supplier_id', $supplierId))
                ->where('currency', $business->base_currency)
                ->orderBy('price')
                ->first();

            $rows[] = [
                'product_id' => (int) $product->getKey(),
                'product_name' => $product->name_ar,
                'sku' => $product->sku,
                'last_from_supplier' => $summary['last_from_supplier'],
                'last_from_any' => $summary['last_from_any'],
                'lowest_12m' => $summary['lowest_12m'],
                'average_cost' => $summary['average_cost'],
                'lowest_verified_quote' => $lowestQuote !== null ? (string) $lowestQuote->price : null,
            ];
        }

        return $rows;
    }
}
