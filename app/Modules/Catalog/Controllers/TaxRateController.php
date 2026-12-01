<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Catalog\Models\TaxRate;
use App\Modules\Catalog\Support\TaxCalculator;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Tax rates + VAT settings (F3.9). Creating a rate
 * auto-closes the previous open-ended rate (its
 * effective_to becomes the day before the new rate's
 * effective_from) — a rate change never rewrites
 * history. Rates are never edited in place: `rate`
 * and `effective_from` are immutable once created.
 */
final class TaxRateController extends Controller
{
    use ResolvesBusiness;

    public function index(int $business): Response
    {
        $business = $this->accessibleBusiness($business);
        Gate::authorize('manage', [TaxRate::class, $business]);

        $settings = $business->settings;
        $vatEnabled = $settings !== null ? $settings->vat_enabled : false;
        $defaultTaxClass = $settings !== null ? $settings->default_tax_class : TaxCalculator::CLASS_EXEMPT;
        $taxInclusive = $settings !== null ? $settings->tax_inclusive : false;
        $rates = TaxRate::query()
            ->where('business_id', $business->getKey())
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->get()
            ->map(fn (TaxRate $rate) => [
                'id' => $rate->getKey(),
                'name' => $rate->name,
                'rate' => $rate->rate,
                'effective_from' => $rate->effective_from->toDateString(),
                'effective_to' => $rate->effective_to?->toDateString(),
                'is_active' => $rate->is_active,
            ])->all();

        return Inertia::render('Catalog/Tax/Index', [
            'business' => ['id' => $business->getKey(), 'name' => $business->name],
            'settings' => [
                'vat_enabled' => $vatEnabled,
                'default_tax_class' => $defaultTaxClass,
                'tax_inclusive' => $taxInclusive,
            ],
            'taxClasses' => TaxCalculator::CLASSES,
            'rates' => $rates,
            'hasRates' => $rates !== [],
        ]);
    }

    public function store(int $business, Request $request): RedirectResponse
    {
        $business = $this->accessibleBusiness($business);
        Gate::authorize('manage', [TaxRate::class, $business]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'effective_from' => ['required', 'date'],
        ]);

        $from = CarbonImmutable::parse($validated['effective_from']);

        // Close the previous open-ended rate the day
        // before the new one takes effect.
        TaxRate::query()
            ->where('business_id', $business->getKey())
            ->where('is_active', true)
            ->whereNull('effective_to')
            ->update(['effective_to' => $from->subDay()->toDateString()]);

        TaxRate::create([
            'business_id' => $business->getKey(),
            'name' => $validated['name'],
            'rate' => $validated['rate'],
            'effective_from' => $from->toDateString(),
        ]);

        return redirect()->route('businesses.catalog.tax.index', $business)
            ->with('success', trans('catalog.tax_rate_created'));
    }

    public function deactivate(int $business, int $rate): RedirectResponse
    {
        $business = $this->accessibleBusiness($business);
        Gate::authorize('manage', [TaxRate::class, $business]);

        $rate = TaxRate::query()
            ->where('business_id', $business->getKey())
            ->findOrFail($rate);
        $rate->update(['is_active' => false]);

        return redirect()->route('businesses.catalog.tax.index', $business)
            ->with('success', trans('catalog.tax_rate_deactivated'));
    }

    public function updateSettings(int $business, Request $request): RedirectResponse
    {
        $business = $this->accessibleBusiness($business);
        Gate::authorize('manage', [TaxRate::class, $business]);

        $validated = $request->validate([
            'vat_enabled' => ['nullable', 'boolean'],
            'default_tax_class' => ['required', 'string', 'in:'.implode(',', TaxCalculator::CLASSES)],
            'tax_inclusive' => ['nullable', 'boolean'],
        ]);

        $business->settings()->updateOrCreate(
            ['business_id' => $business->getKey()],
            [
                'vat_enabled' => $validated['vat_enabled'] ?? false,
                'default_tax_class' => $validated['default_tax_class'],
                'tax_inclusive' => $validated['tax_inclusive'] ?? false,
            ],
        );

        return redirect()->route('businesses.catalog.tax.index', $business)
            ->with('success', trans('catalog.tax_settings_updated'));
    }
}
