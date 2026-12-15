<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Actions\ApplyBulkPriceUpdateAction;
use App\Modules\Catalog\Actions\UndoBulkPriceUpdateAction;
use App\Modules\Catalog\Models\Brand;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\PriceHistory;
use App\Modules\Catalog\Models\PriceList;
use App\Modules\Catalog\Requests\BulkPriceApplyRequest;
use App\Modules\Catalog\Requests\BulkPricePreviewRequest;
use App\Modules\Catalog\Support\BulkPriceUpdateService;
use App\Modules\Identity\Models\User;
use App\Modules\Parties\Models\Supplier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Bulk price updates (F3.3, E3.5 + E3.6). Preview is a pure
 * computation — a cancelled preview changes nothing. Apply
 * recomputes with the same function and writes atomically.
 * Undo is a new audited reversal.
 */
final class BulkPriceController extends Controller
{
    use ResolvesBusiness;

    public function __construct(
        private readonly BulkPriceUpdateService $service,
    ) {}

    public function index(int $business): Response
    {
        $business = $this->accessibleBusiness($business);

        Gate::authorize('viewAny', [PriceHistory::class, $business]);

        return Inertia::render('Catalog/BulkPrices/Index', $this->pageProps($business));
    }

    public function preview(
        int $business,
        BulkPricePreviewRequest $request,
    ): Response {
        $business = $this->accessibleBusiness($business);

        $this->authorizeBulk($business);

        $data = $request->validated();

        $preview = $this->service->preview(
            $business,
            $this->filters($data),
            $data['mode'],
            (string) $data['amount'],
            (string) $data['rounding_step'],
        );

        return Inertia::render('Catalog/BulkPrices/Index', array_merge(
            $this->pageProps($business),
            ['preview' => $preview, 'previewInput' => $data],
        ));
    }

    public function apply(
        int $business,
        BulkPriceApplyRequest $request,
        ApplyBulkPriceUpdateAction $action,
    ): RedirectResponse {
        $business = $this->accessibleBusiness($business);

        $this->authorizeBulk($business);

        $data = $request->validated();

        $action(
            $business,
            $this->filters($data),
            $data['mode'],
            (string) $data['amount'],
            (string) $data['rounding_step'],
            $this->user(),
            $data['reason'] ?? null,
        );

        return redirect()->route('businesses.bulk-prices.index', $business)
            ->with('success', trans('pricing.bulk_applied'));
    }

    public function undo(
        int $business,
        string $batch,
        UndoBulkPriceUpdateAction $action,
    ): RedirectResponse {
        $business = $this->accessibleBusiness($business);

        $this->authorizeBulk($business);

        $action($business, $batch, $this->user(), null);

        return redirect()->route('businesses.bulk-prices.index', $business)
            ->with('success', trans('pricing.bulk_undone'));
    }

    /** @return array<string, mixed> */
    private function pageProps(Business $business): array
    {
        $batchRows = PriceHistory::query()
            ->where('business_id', $business->getKey())
            ->whereNotNull('batch_id')
            ->selectRaw('batch_id, min(created_at) as created_at, count(*) as changes, min(changed_by) as changed_by, min(reason) as reason')
            ->groupBy('batch_id')
            ->orderByDesc('created_at')
            ->get();

        $executorNames = User::query()
            ->whereIn('id', $batchRows->pluck('changed_by')->filter()->all())
            ->pluck('name', 'id');

        $batches = $batchRows->map(fn (PriceHistory $row) => [
            'batch_id' => $row->batch_id,
            'created_at' => (string) $row->created_at,
            'changes' => (int) $row->getAttribute('changes'),
            'executor_name' => $row->changed_by !== null ? ($executorNames[$row->changed_by] ?? null) : null,
            'reason' => $row->reason,
        ])->all();

        $categories = Category::query()
            ->where('business_id', $business->getKey())
            ->orderBy('name_ar')
            ->get(['id', 'name_ar']);
        $brands = Brand::query()
            ->where('business_id', $business->getKey())
            ->orderBy('name')
            ->get(['id', 'name']);
        $priceLists = PriceList::query()
            ->where('business_id', $business->getKey())
            ->orderBy('name')
            ->get(['id', 'name']);
        $suppliers = Supplier::query()
            ->where('business_id', $business->getKey())
            ->where('status', Supplier::STATUS_ACTIVE)
            ->orderBy('name')
            ->get(['id', 'name']);

        return [
            'business' => ['id' => $business->getKey(), 'name' => $business->name],
            'categories' => $categories,
            'brands' => $brands,
            'suppliers' => $suppliers,
            'priceLists' => $priceLists,
            'batches' => $batches,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function filters(array $data): array
    {
        return [
            'category_id' => $data['category_id'] ?? null,
            'brand_id' => $data['brand_id'] ?? null,
            'supplier_id' => $data['supplier_id'] ?? null,
            'price_list_id' => $data['price_list_id'] ?? null,
            'product_ids' => $data['product_ids'] ?? [],
        ];
    }

    private function authorizeBulk(Business $business): void
    {
        Gate::authorize('bulkUpdate', [PriceHistory::class, $business]);
    }
}
