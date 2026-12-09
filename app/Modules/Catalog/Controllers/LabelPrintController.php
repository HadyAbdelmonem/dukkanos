<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Models\CableRoll;
use App\Modules\Catalog\Models\LabelTemplate;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Support\BarcodeService;
use App\Modules\Catalog\Support\LabelBarcodeResolver;
use App\Modules\Catalog\Support\PriceResolver;
use App\Modules\Catalog\Support\SeedDefaultLabelTemplates;
use App\Modules\Catalog\Support\SeedDefaultPriceList;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Barcode label printing (F3.8): a browser-print page
 * for a batch of items. Each item names a product +
 * an optional unit + an optional variant + copies; the
 * barcode is resolved variant → unit → product (see
 * LabelBarcodeResolver). The same endpoint is the seam
 * F7.3's receipt printing will call — the item shape is
 * the contract.
 *
 * Items arrive as `items[product_id][copies|unit_id|
 * variant_id]` (from the product-index selection form)
 * or as a JSON `items` array.
 */
final class LabelPrintController extends Controller
{
    use ResolvesBusiness;

    public function __invoke(int $business, Request $request): Response
    {
        $business = $this->accessibleBusiness($business);
        Gate::authorize('printLabels', [Product::class, $business]);

        app(SeedDefaultLabelTemplates::class)->for($business);

        $validated = $request->validate([
            'template_id' => ['nullable', 'integer'],
            'roll_id' => ['nullable', 'integer'],
            'items' => ['required_without:roll_id', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer'],
            'items.*.unit_id' => ['nullable', 'integer'],
            'items.*.variant_id' => ['nullable', 'integer'],
            'items.*.copies' => ['nullable', 'integer', 'min:1', 'max:99'],
        ]);

        $template = $this->templateOf(
            $business,
            isset($validated['template_id']) ? (int) $validated['template_id'] : null,
        );
        $barcodes = new BarcodeService;
        $resolver = new LabelBarcodeResolver;
        $priceResolver = app(PriceResolver::class);
        $retailList = app(SeedDefaultPriceList::class)->for($business);

        $labels = [];
        $skipped = [];

        // A cable roll label (Batch D): the roll's own barcode
        // (or its roll code) on the same template infra.
        if (isset($validated['roll_id'])) {
            $roll = CableRoll::query()
                ->where('business_id', $business->getKey())
                ->with('product:id,name_ar,sku')
                ->find((int) $validated['roll_id']);

            if ($roll !== null) {
                $rendered = $barcodes->render($roll->barcode ?? $roll->roll_code);
                $labels[] = [
                    'product_id' => $roll->product_id,
                    'name_ar' => $roll->product->name_ar.' — '.$roll->roll_code,
                    'sku' => $roll->roll_code,
                    'unit_name' => null,
                    'price' => null,
                    'barcode_value' => $rendered['value'],
                    'barcode_type' => $rendered['type'],
                    'barcode_svg' => $rendered['svg'],
                ];
            }
        }

        foreach ($validated['items'] ?? [] as $item) {
            $product = Product::query()
                ->where('business_id', $business->getKey())
                ->where('status', Product::STATUS_ACTIVE)
                ->find((int) $item['product_id']);

            if ($product === null) {
                // A foreign or archived product in the
                // selection is skipped and reported — the
                // batch never prints another product's
                // label in its place.
                $skipped[] = [
                    'product_id' => (int) $item['product_id'],
                    'reason' => trans('catalog.label_product_unavailable'),
                ];

                continue;
            }

            $unitId = isset($item['unit_id']) ? (int) $item['unit_id'] : null;
            $variantId = isset($item['variant_id']) ? (int) $item['variant_id'] : null;
            $resolved = $resolver->resolve($product, $unitId, $variantId);

            if ($resolved['barcode'] === null) {
                $skipped[] = [
                    'product_id' => $product->getKey(),
                    'name_ar' => $product->name_ar,
                    'reason' => trans('catalog.label_no_barcode'),
                ];

                continue;
            }

            $baseUnit = $product->baseUnit();
            $price = null;
            if ($baseUnit !== null) {
                $resolvedPrice = $priceResolver->resolve(
                    $product, $variantId, $baseUnit->unit_id, $retailList->getKey(), '1',
                );
                $price = $resolvedPrice?->price;
            }

            $unitName = null;
            if ($unitId !== null) {
                $unitName = $product->productUnits()->where('unit_id', $unitId)->first()?->unit?->name_ar;
            }

            $rendered = $barcodes->render($resolved['barcode']);
            $copies = isset($item['copies']) ? (int) $item['copies'] : 1;
            for ($i = 0; $i < $copies; $i++) {
                $labels[] = [
                    'product_id' => $product->getKey(),
                    'name_ar' => $product->name_ar,
                    'sku' => $product->sku,
                    'unit_name' => $unitName,
                    'price' => $price,
                    'barcode_value' => $rendered['value'],
                    'barcode_type' => $rendered['type'],
                    'barcode_svg' => $rendered['svg'],
                ];
            }
        }

        $templates = LabelTemplate::query()
            ->where('business_id', $business->getKey())
            ->orderBy('name')
            ->get()
            ->map(fn (LabelTemplate $t) => [
                'id' => $t->getKey(),
                'name' => $t->name,
                'width_mm' => $t->width_mm,
                'height_mm' => $t->height_mm,
                'columns' => $t->columns,
            ])->all();

        return Inertia::render('Catalog/Labels/Print', [
            'business' => ['id' => $business->getKey(), 'name' => $business->name],
            'items' => array_values($validated['items'] ?? []),
            'rollId' => isset($validated['roll_id']) ? (int) $validated['roll_id'] : null,
            'template' => [
                'id' => $template->getKey(),
                'name' => $template->name,
                'width_mm' => $template->width_mm,
                'height_mm' => $template->height_mm,
                'columns' => $template->columns,
                'show_name' => $template->show_name,
                'show_price' => $template->show_price,
                'show_sku' => $template->show_sku,
            ],
            'templates' => $templates,
            'labels' => $labels,
            'skipped' => $skipped,
        ]);
    }

    private function templateOf(Business $business, ?int $templateId): LabelTemplate
    {
        if ($templateId !== null) {
            $template = LabelTemplate::query()
                ->where('business_id', $business->getKey())
                ->find($templateId);

            if ($template !== null) {
                return $template;
            }
        }

        return LabelTemplate::query()
            ->where('business_id', $business->getKey())
            ->where('is_default', true)
            ->firstOrFail();
    }
}
