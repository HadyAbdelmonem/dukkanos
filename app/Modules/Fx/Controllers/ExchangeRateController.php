<?php

declare(strict_types=1);

namespace App\Modules\Fx\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Fx\Actions\DeactivateExchangeRateAction;
use App\Modules\Fx\Actions\RecordExchangeRateAction;
use App\Modules\Fx\Models\ExchangeRate;
use App\Modules\Fx\Requests\StoreExchangeRateRequest;
use App\Modules\Fx\Support\Currencies;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Exchange rates (F14.1): the manual rate history per
 * foreign currency. Recording a rate auto-closes the
 * previous open-ended rate of the same currency — a rate
 * change never rewrites history. The rate and the
 * effective_from are immutable once created. Everything
 * here is `fx.manage` (owner/manager/accountant — the
 * F14.1 permission, same templates as `tax.manage`).
 */
final class ExchangeRateController extends Controller
{
    use ResolvesBusiness;

    public function index(int $business): Response
    {
        $businessModel = $this->accessibleBusiness($business);
        Gate::authorize('manage', [ExchangeRate::class, $businessModel]);

        $settings = $businessModel->settings;
        $baseCurrency = $settings !== null && $settings->currency !== '' ? strtoupper($settings->currency) : 'EGP';

        // Batch D: currency filter + pagination.
        $currency = request()->query('currency');
        $query = ExchangeRate::query()->where('business_id', $businessModel->getKey());

        if (is_string($currency) && $currency !== '') {
            $query->where('currency', strtoupper($currency));
        }

        $rates = $query
            ->orderBy('currency')
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('Business/Fx/ExchangeRates/Index', [
            'business' => [
                'id' => $businessModel->getKey(),
                'name' => $businessModel->name,
            ],
            'baseCurrency' => $baseCurrency,
            'currencies' => Currencies::LIST,
            'rates' => $rates->through(fn (ExchangeRate $rate): array => [
                'id' => $rate->getKey(),
                'currency' => $rate->currency,
                'rate' => (string) $rate->rate,
                'effective_from' => $rate->effective_from->format('Y-m-d'),
                'effective_to' => $rate->effective_to?->format('Y-m-d'),
                'is_active' => $rate->is_active,
            ]),
            'filters' => ['currency' => is_string($currency) ? $currency : null],
            'canManage' => Gate::allows('manage', [ExchangeRate::class, $businessModel]),
        ]);
    }

    public function store(int $business, StoreExchangeRateRequest $request): RedirectResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        Gate::authorize('manage', [ExchangeRate::class, $businessModel]);

        $validated = $request->validated();

        app(RecordExchangeRateAction::class)(
            $businessModel,
            (string) $validated['currency'],
            (string) $validated['rate'],
            CarbonImmutable::parse($validated['effective_from']),
            $this->user(),
        );

        return redirect()->route('businesses.exchange-rates.index', $businessModel)
            ->with('success', trans('fx.rate_recorded'));
    }

    public function deactivate(int $business, int $rate): RedirectResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        Gate::authorize('manage', [ExchangeRate::class, $businessModel]);

        $rateModel = ExchangeRate::query()
            ->where('business_id', $businessModel->getKey())
            ->findOrFail($rate);

        app(DeactivateExchangeRateAction::class)($businessModel, $rateModel, $this->user());

        return redirect()->route('businesses.exchange-rates.index', $businessModel)
            ->with('success', trans('fx.rate_deactivated'));
    }
}
