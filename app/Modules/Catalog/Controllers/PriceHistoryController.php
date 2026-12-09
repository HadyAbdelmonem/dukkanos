<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Models\PriceHistory;
use App\Modules\Catalog\Models\PriceList;
use App\Modules\Catalog\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Price-history viewer (F3.3, E3.4). Read-only by design —
 * history rows are never edited or deleted.
 */
final class PriceHistoryController extends Controller
{
    use ResolvesBusiness;

    public function index(int $business, int $product, Request $request): Response
    {
        $business = $this->accessibleBusiness($business);
        $product = $this->productOf($business, $product);

        Gate::authorize('viewAny', [PriceHistory::class, $business]);

        $priceListId = $request->query('price_list_id');
        $from = $request->query('from');
        $to = $request->query('to');

        $rows = PriceHistory::query()
            ->where('business_id', $business->getKey())
            ->where('product_id', $product->getKey())
            ->when(is_numeric($priceListId), fn ($q) => $q->where('price_list_id', (int) $priceListId))
            ->when(is_string($from) && $from !== '', fn ($q) => $q->whereDate('created_at', '>=', $from))
            ->when(is_string($to) && $to !== '', fn ($q) => $q->whereDate('created_at', '<=', $to))
            ->with(['changedBy:id,name'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('Catalog/Products/PriceHistory', [
            'business' => ['id' => $business->getKey(), 'name' => $business->name],
            'product' => ['id' => $product->getKey(), 'name_ar' => $product->name_ar],
            'history' => $rows,
            'price_lists' => PriceList::query()
                ->where('business_id', $business->getKey())
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn ($list) => ['id' => $list->id, 'name' => $list->name])
                ->all(),
            'filters' => [
                'price_list_id' => is_numeric($priceListId) ? (string) $priceListId : null,
                'from' => is_string($from) && $from !== '' ? $from : null,
                'to' => is_string($to) && $to !== '' ? $to : null,
            ],
        ]);
    }

    private function productOf(Business $business, int $id): Product
    {
        return Product::query()
            ->where('business_id', $business->getKey())
            ->findOrFail($id);
    }
}
