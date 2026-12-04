<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Accounting\Actions\CloseAccountingPeriodAction;
use App\Modules\Accounting\Actions\CloseFiscalYearAction;
use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\ReopenAccountingPeriodAction;
use App\Modules\Accounting\Models\AccountingPeriod;
use App\Modules\Accounting\Requests\GenerateFiscalYearRequest;
use App\Modules\Accounting\Requests\ReopenAccountingPeriodRequest;
use App\Modules\Business\Controllers\ResolvesBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Accounting periods (F4.3): the monthly periods
 * of a fiscal year, generated from the business
 * settings' fiscal-year start, plus explicit
 * close/reopen.
 */
final class AccountingPeriodsController extends Controller
{
    use ResolvesBusiness;

    public function index(int $business): Response
    {
        $business = $this->accessibleBusiness($business);
        Gate::authorize('viewAny', [AccountingPeriod::class, $business]);

        $periods = AccountingPeriod::query()
            ->where('business_id', $business->getKey())
            ->orderBy('period_start')
            ->get(['id', 'fiscal_year', 'period_start', 'period_end', 'status'])
            ->map(fn (AccountingPeriod $period) => [
                'id' => $period->getKey(),
                'fiscal_year' => $period->fiscal_year,
                'period_start' => $period->period_start->toDateString(),
                'period_end' => $period->period_end->toDateString(),
                'status' => $period->status,
            ])->all();

        return Inertia::render('Accounting/Periods/Index', [
            'business' => ['id' => $business->getKey(), 'name' => $business->name],
            'periods' => $periods,
        ]);
    }

    public function generate(int $business, GenerateFiscalYearRequest $request): RedirectResponse
    {
        $business = $this->accessibleBusiness($business);
        Gate::authorize('update', [AccountingPeriod::class, $business]);

        app(GenerateFiscalYearPeriodsAction::class)(
            $business,
            (int) $request->validated()['fiscal_year'],
            $request->user(),
        );

        return redirect()->route('businesses.accounting.periods.index', $business)
            ->with('success', trans('accounting.periods_generated'));
    }

    public function close(int $business, int $period): RedirectResponse
    {
        $business = $this->accessibleBusiness($business);

        $period = $this->resolvePeriod($business->getKey(), $period);
        Gate::authorize('update', [AccountingPeriod::class, $business]);

        app(CloseAccountingPeriodAction::class)(
            $period,
            request()->user(),
        );

        return redirect()->route('businesses.accounting.periods.index', $business)
            ->with('success', trans('accounting.period_closed_success'));
    }

    public function reopen(int $business, int $period, ReopenAccountingPeriodRequest $request): RedirectResponse
    {
        $business = $this->accessibleBusiness($business);

        $period = $this->resolvePeriod($business->getKey(), $period);
        Gate::authorize('update', [AccountingPeriod::class, $business]);

        app(ReopenAccountingPeriodAction::class)(
            $period,
            $request->validated()['reason'],
            request()->user(),
        );

        return redirect()->route('businesses.accounting.periods.index', $business)
            ->with('success', trans('accounting.period_reopened'));
    }

    /**
     * Year-end close (F11.2): posts the closing
     * journal for the period's fiscal year and
     * closes its last period. The action enforces
     * every precondition (12 periods, first eleven
     * closed, last open, no existing closing
     * journal).
     */
    public function yearEndClose(int $business, int $period): RedirectResponse
    {
        $business = $this->accessibleBusiness($business);

        $period = $this->resolvePeriod($business->getKey(), $period);
        Gate::authorize('update', [AccountingPeriod::class, $business]);

        $entry = app(CloseFiscalYearAction::class)(
            $business,
            $period,
            request()->user(),
        );

        return redirect()->route('businesses.accounting.periods.index', $business)
            ->with('success', trans('accounting.year_end_closed', ['document' => $entry->document_number]));
    }

    private function resolvePeriod(int $businessId, int $periodId): AccountingPeriod
    {
        return AccountingPeriod::query()
            ->where('business_id', $businessId)
            ->findOrFail($periodId);
    }
}
