<?php

declare(strict_types=1);

namespace App\Modules\Fx\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Fx\Models\FxRevaluation;
use App\Modules\Fx\Requests\StoreFxRevaluationRequest;
use App\Modules\Fx\Services\FxRevaluationService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * FX revaluations (F14.3): run the period-end revaluation and
 * reverse one. Both require `fx.manage` (owner/manager/accountant).
 * A revaluation prices open foreign balances at the rate in force
 * on its date; the reversal posts the flipped lines the day after
 * and is refused a second time.
 */
final class FxRevaluationController extends Controller
{
    use ResolvesBusiness;

    public function index(int $business): Response
    {
        $businessModel = $this->accessibleBusiness($business);
        Gate::authorize('viewAny', [FxRevaluation::class, $businessModel]);

        $settings = $businessModel->settings;
        $baseCurrency = $settings !== null && $settings->currency !== '' ? strtoupper($settings->currency) : 'EGP';

        $revaluations = FxRevaluation::query()
            ->where('business_id', $businessModel->getKey())
            ->orderByDesc('revalued_at')
            ->orderBy('currency')
            ->get()
            ->map(fn (FxRevaluation $revaluation): array => [
                'id' => $revaluation->getKey(),
                'revalued_at' => $revaluation->revalued_at->format('Y-m-d'),
                'currency' => $revaluation->currency,
                'rate' => (string) $revaluation->rate,
                'status' => $revaluation->status,
                'journal_entry_id' => $revaluation->journal_entry_id,
                'journal_document_number' => $revaluation->journalEntry?->document_number,
                'reversal_journal_entry_id' => $revaluation->reversal_journal_entry_id,
                'reversal_document_number' => $revaluation->reversalJournalEntry?->document_number,
                'reversed_at' => $revaluation->reversed_at?->format('Y-m-d'),
            ])
            ->all();

        return Inertia::render('Business/Fx/Revaluations/Index', [
            'business' => [
                'id' => $businessModel->getKey(),
                'name' => $businessModel->name,
            ],
            'baseCurrency' => $baseCurrency,
            'revaluations' => $revaluations,
            'today' => CarbonImmutable::today()->format('Y-m-d'),
        ]);
    }

    public function store(int $business, StoreFxRevaluationRequest $request): RedirectResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        Gate::authorize('create', [FxRevaluation::class, $businessModel]);

        $result = app(FxRevaluationService::class)->revalue(
            $businessModel,
            CarbonImmutable::parse((string) $request->validated()['revalued_at']),
            $this->user(),
        );

        return redirect()
            ->route('businesses.fx-revaluations.index', ['business' => $businessModel->getKey()])
            ->with('success', trans('fx.revaluation_run', ['count' => count($result['revaluations'])]));
    }

    public function reverse(int $business, FxRevaluation $revaluation): RedirectResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        Gate::authorize('reverse', [FxRevaluation::class, $businessModel, $revaluation]);

        if ((int) $revaluation->business_id !== (int) $businessModel->getKey()) {
            abort(404);
        }

        app(FxRevaluationService::class)->reverse($businessModel, $revaluation, $this->user());

        return redirect()
            ->route('businesses.fx-revaluations.index', ['business' => $businessModel->getKey()])
            ->with('success', trans('fx.revaluation_reversed'));
    }
}
