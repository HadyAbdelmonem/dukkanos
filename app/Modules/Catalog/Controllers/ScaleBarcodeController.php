<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Support\ScaleBarcodeConfig;
use App\Modules\Catalog\Support\ScaleBarcodeException;
use App\Modules\Catalog\Support\ScaleBarcodeParser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Scale barcode settings (F3.10): the business's scale
 * layout (prefixes, item-code length/position, value
 * field, decimals, check-digit flag) plus a test-parse
 * box so staff can scan a code and see what it
 * resolves to before using it at the POS.
 */
final class ScaleBarcodeController extends Controller
{
    use ResolvesBusiness;

    public function index(int $business): Response
    {
        $business = $this->accessibleBusiness($business);
        Gate::authorize('manageScale', [Product::class, $business]);

        $config = ScaleBarcodeConfig::fromArray(
            $business->settings?->scale_barcode_config,
        );

        return Inertia::render('Catalog/ScaleBarcodes/Index', [
            'business' => ['id' => $business->getKey(), 'name' => $business->name],
            'config' => $config->toArray(),
        ]);
    }

    public function update(int $business, Request $request): RedirectResponse
    {
        $business = $this->accessibleBusiness($business);
        Gate::authorize('manageScale', [Product::class, $business]);

        $validated = $request->validate([
            'prefixes' => ['required', 'array', 'min:1', 'max:10'],
            'prefixes.*' => ['required', 'string', 'regex:/^\d{2}$/'],
            'item_code_length' => ['required', 'integer', 'min:1', 'max:8'],
            'item_code_position' => ['required', 'integer', 'min:0', 'max:8'],
            'value_field' => ['required', 'string', 'in:weight,price'],
            'value_decimals' => ['required', 'integer', 'min:0', 'max:4'],
            'check_digit' => ['nullable', 'boolean'],
        ]);

        $business->settings()->updateOrCreate(
            ['business_id' => $business->getKey()],
            ['scale_barcode_config' => $validated],
        );

        return redirect()->route('businesses.catalog.scale.index', $business)
            ->with('success', trans('catalog.scale_settings_updated'));
    }

    /**
     * Test-parse a scanned code against the business's
     * config (the same parser the POS will call).
     */
    public function parse(int $business, Request $request): Response
    {
        $business = $this->accessibleBusiness($business);
        Gate::authorize('manageScale', [Product::class, $business]);

        $validated = $request->validate([
            'barcode' => ['required', 'string', 'max:32'],
        ]);

        try {
            $result = app(ScaleBarcodeParser::class)->parse($business, $validated['barcode']);

            return Inertia::render('Catalog/ScaleBarcodes/Index', [
                'business' => ['id' => $business->getKey(), 'name' => $business->name],
                'config' => ScaleBarcodeConfig::fromArray(
                    $business->settings?->scale_barcode_config,
                )->toArray(),
                'parsed' => [
                    'product_id' => $result->product->getKey(),
                    'product_name' => $result->product->name_ar,
                    'item_code' => $result->itemCode,
                    'value_field' => $result->valueField,
                    'value' => $result->value,
                    'quantity' => $result->quantity,
                    'line_total' => $result->lineTotal,
                ],
                'parseError' => null,
            ]);
        } catch (ScaleBarcodeException $exception) {
            return Inertia::render('Catalog/ScaleBarcodes/Index', [
                'business' => ['id' => $business->getKey(), 'name' => $business->name],
                'config' => ScaleBarcodeConfig::fromArray(
                    $business->settings?->scale_barcode_config,
                )->toArray(),
                'parsed' => null,
                'parseError' => trans('catalog.'.$exception->getMessage()),
            ]);
        }
    }
}
