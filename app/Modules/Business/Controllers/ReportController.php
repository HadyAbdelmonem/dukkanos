<?php

declare(strict_types=1);

namespace App\Modules\Business\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Business\Models\Branch;
use App\Modules\Business\Requests\ShowReportRequest;
use App\Modules\Business\Services\EstimateService;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Business\Services\ReportService;
use App\Modules\Business\Support\ReportRegistry;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The F10.2 report library: one index (the registry, filtered
 * by permission) and one generic runner page. The controller
 * resolves the business, checks `reports.view` (+
 * `sales.view_profit` for profit runners), validates the period
 * in the business timezone and hands the computation to
 * ReportService — no money logic lives here.
 */
final class ReportController extends Controller
{
    use ResolvesBusiness;

    public function __construct(
        private readonly PermissionService $permissions,
        private readonly ReportService $reports,
        private readonly EstimateService $estimates,
    ) {}

    public function index(int $business): Response|JsonResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        abort_unless($this->permissions->userCan($this->user(), $businessModel, 'reports.view'), 403);

        $props = [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'reports' => ReportRegistry::visibleFor($this->user(), $businessModel, $this->permissions),
        ];

        if (request()->wantsJson()) {
            return response()->json($props);
        }

        return Inertia::render('Business/Reports/Index', $props);
    }

    public function show(int $business, string $report, ShowReportRequest $request): Response|JsonResponse|RedirectResponse
    {
        $businessModel = $this->accessibleBusiness($business);

        $definition = ReportRegistry::find($report);
        abort_if($definition === null, 404);

        // Installment aging (F15.1) is gated on
        // `installments.manage`, never on `reports.view`
        // (the accountant has installments.manage but may
        // not have reports.view).
        if (($definition['installments'] ?? false) === true) {
            abort_unless($this->permissions->userCan($this->user(), $businessModel, 'installments.manage'), 403);
        } else {
            abort_unless($this->permissions->userCan($this->user(), $businessModel, 'reports.view'), 403);
        }

        // Link reports already exist as pages — the library is
        // their index, so send the viewer straight there.
        if ($definition['kind'] === 'link') {
            // The linked pages name their period `date_from`/
            // `date_to` while the library and every runner name it
            // `from`/`to`. Carry the period (and any other filter)
            // across, so a report link opens on the dates the
            // viewer asked for instead of the page's own default.
            $carried = [];

            foreach ($request->query() as $key => $value) {
                if (! is_scalar($value) || (string) $value === '') {
                    continue;
                }

                if ($key === 'from') {
                    $carried['date_from'] = (string) $value;

                    continue;
                }

                if ($key === 'to') {
                    $carried['date_to'] = (string) $value;

                    continue;
                }

                $carried[$key] = (string) $value;
            }

            $url = '/businesses/'.$businessModel->getKey().$definition['url'];

            return redirect($carried === [] ? $url : $url.'?'.http_build_query($carried));
        }

        abort_if($definition['kind'] !== 'runner', 404);

        if (($definition['profit'] ?? false) === true) {
            abort_unless($this->permissions->userCan($this->user(), $businessModel, 'sales.view_profit'), 403);
        }

        $tz = $businessModel->timezone ?: 'Africa/Cairo';
        $today = CarbonImmutable::now($tz)->toDateString();
        $monthStart = CarbonImmutable::now($tz)->startOfMonth()->toDateString();

        /** @var array{from?: string|null, to?: string|null, branch_id?: int|null, account_id?: int|null} $validated */
        $validated = $request->validated();

        $from = $validated['from'] ?? $monthStart;
        $to = $validated['to'] ?? $today;
        $branchId = isset($validated['branch_id']) ? (int) $validated['branch_id'] : null;
        $accountId = isset($validated['account_id']) ? (int) $validated['account_id'] : null;

        // Calendar-date rules, judged in the business timezone
        // (the F10.1 pattern: from <= to, neither after today).
        if ($from > $to || $to > $today) {
            throw ValidationException::withMessages([
                'to' => trans('reports.invalid_period'),
            ]);
        }

        if ($branchId !== null) {
            $exists = Branch::query()
                ->where('business_id', $businessModel->getKey())
                ->where('id', $branchId)
                ->exists();

            if (! $exists) {
                throw ValidationException::withMessages([
                    'branch_id' => trans('reports.branch_invalid'),
                ]);
            }
        }

        if ($accountId !== null) {
            $exists = ChartOfAccount::query()
                ->where('business_id', $businessModel->getKey())
                ->where('id', $accountId)
                ->exists();

            if (! $exists) {
                throw ValidationException::withMessages([
                    'account_id' => trans('reports.account_invalid'),
                ]);
            }
        }

        $data = $this->reports->run($businessModel, $report, $from, $to, $branchId, $this->user(), $accountId);

        // Estimate labelling (F11.6): period reports computed
        // from posted journals are estimates while drafts dated
        // inside the period are unposted. Point-in-time snapshots
        // (aging, slow movers, variances) are exact as of their
        // snapshot — a draft changes nothing until it posts —
        // so they carry no badge.
        $estimates = $definition['basis'] === ReportRegistry::BASIS_POINT_IN_TIME
            ? ['total' => 0, 'by_type' => ['sales_invoice' => 0, 'purchase_invoice' => 0, 'sales_return' => 0, 'purchase_return' => 0]]
            : $this->estimates->draftsInPeriod($businessModel, $from, $to, $branchId);

        $props = [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'branches' => Branch::query()
                ->where('business_id', $businessModel->getKey())
                ->orderBy('id')
                ->get(['id', 'name_ar'])
                ->map(fn (Branch $branch) => ['id' => (int) $branch->getKey(), 'name_ar' => (string) $branch->name_ar])
                ->all(),
            'report' => $data,
            'estimates' => $estimates,
            // General-ledger drill-down (F11.1): the account picker
            // reads this list, and accountId is the account already
            // picked (null = every account).
            'accounts' => $report === 'general_ledger'
                ? ChartOfAccount::query()
                    ->where('business_id', $businessModel->getKey())
                    ->where('is_active', true)
                    ->orderBy('code')
                    ->get(['id', 'code', 'name_ar'])
                    ->map(fn (ChartOfAccount $account): array => [
                        'id' => (int) $account->getKey(),
                        'code' => (string) $account->code,
                        'name_ar' => (string) $account->name_ar,
                    ])
                    ->all()
                : null,
            'accountId' => $accountId,
        ];

        if ($request->wantsJson()) {
            return response()->json($props);
        }

        return Inertia::render('Business/Reports/Show', $props);
    }
}
