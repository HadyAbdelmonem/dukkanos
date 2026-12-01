<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Support\CatalogSearchService;
use App\Modules\Catalog\Support\CatalogSpreadsheetService;
use App\Modules\Catalog\Support\PriceResolver;
use App\Modules\Catalog\Support\SeedDefaultPriceList;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Catalog export (F3.7): the same columns as the import
 * template, one row per ACTIVE product, tenant-scoped,
 * filtered by category/search, gated on `catalog.export`
 * (Owner + Manager only).
 */
final class CatalogExportController extends Controller
{
    use ResolvesBusiness;

    public function __invoke(int $business, Request $request): BinaryFileResponse
    {
        $business = $this->accessibleBusiness($business);
        Gate::authorize('export', [Product::class, $business]);

        $format = $request->query('format', 'xlsx');
        $format = in_array($format, ['xlsx', 'csv'], true) ? $format : 'xlsx';

        $query = Product::query()
            ->where('business_id', $business->getKey())
            ->where('status', Product::STATUS_ACTIVE)
            ->with(['category', 'brand', 'productUnits.unit', 'aliases', 'supplierCodes'])
            ->orderBy('name_ar');

        if ($request->filled('category')) {
            $query->where('category_id', (int) $request->query('category'));
        }

        if ($request->filled('search')) {
            $ids = collect((new CatalogSearchService)->search($business, (string) $request->query('search'), 5000)->items())
                ->map(fn (Product $product) => $product->getKey())
                ->all();
            $query->whereIn('id', $ids);
        }

        $rows = [];
        $resolver = app(PriceResolver::class);
        $retailList = app(SeedDefaultPriceList::class)->for($business);
        foreach ($query->get() as $product) {
            $baseUnit = $product->baseUnit();
            $price = null;
            if ($baseUnit !== null) {
                $resolved = $resolver->resolve($product, null, $baseUnit->unit_id, $retailList->getKey(), '1');
                $price = $resolved?->price;
            }

            $firstCode = $product->supplierCodes->first();

            $rows[] = [
                $product->name_ar,
                $product->name_en,
                $product->sku,
                $product->barcode,
                $product->category?->name_ar,
                $product->brand?->name,
                $baseUnit?->unit?->name_ar,
                $price,
                $product->aliases->pluck('alias')->implode('; '),
                $firstCode?->supplier_code,
                $firstCode?->supplier_name,
                $firstCode?->supplier_id !== null ? (string) $firstCode->supplier_id : null,
            ];
        }

        $service = app(CatalogSpreadsheetService::class);
        $path = $service->writeToTemp($service->buildExport($rows), $format);

        $extension = $format === 'csv' ? 'csv' : 'xlsx';

        return response()->download($path, 'catalog-export.'.$extension)->deleteFileAfterSend(true);
    }
}
