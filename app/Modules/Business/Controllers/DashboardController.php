<?php

declare(strict_types=1);

namespace App\Modules\Business\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Business\Models\Branch;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Requests\ShowDashboardRequest;
use App\Modules\Business\Services\DashboardService;
use App\Modules\Business\Services\EstimateService;
use App\Modules\Business\Services\PermissionService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The executive & account-level dashboard (F10.1, E10.1): one
 * read-only page. The controller resolves the business, checks
 * `dashboard.view`, validates the period and hands the computation
 * to DashboardService — no money logic lives here.
 */
final class DashboardController extends Controller
{
    use ResolvesBusiness;

    public function __construct(
        private readonly PermissionService $permissions,
        private readonly DashboardService $dashboard,
        private readonly EstimateService $estimates,
    ) {}

    public function show(int $business, ShowDashboardRequest $request): Response|JsonResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        abort_unless($this->permissions->userCan($this->user(), $businessModel, 'dashboard.view'), 403);

        $tz = $businessModel->timezone ?: 'Africa/Cairo';
        $today = CarbonImmutable::now($tz)->toDateString();

        /** @var array{from?: string|null, to?: string|null, branch_id?: int|null} $validated */
        $validated = $request->validated();

        $from = $validated['from'] ?? $today;
        $to = $validated['to'] ?? $today;
        $branchId = isset($validated['branch_id']) ? (int) $validated['branch_id'] : null;

        // Calendar-date rules, judged in the business timezone:
        // from <= to, and neither date after the Cairo today
        // (the F9.8 future-date pattern: a ValidationException,
        // so JSON callers get a 422 with errors).
        if ($from > $to || $to > $today) {
            throw ValidationException::withMessages([
                'to' => trans('dashboard.invalid_period'),
            ]);
        }

        if ($branchId !== null) {
            $exists = Branch::query()
                ->where('business_id', $businessModel->getKey())
                ->where('id', $branchId)
                ->exists();

            abort_unless($exists, 422);
        }

        $data = $this->dashboard->forPeriod($businessModel, $from, $to, $branchId, $this->user());

        // Estimate labelling (F11.6): the dashboard is computed
        // from posted journals only — drafts in the period make
        // its figures estimates until they post or are cancelled.
        $props = [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'branches' => Branch::query()
                ->where('business_id', $businessModel->getKey())
                ->orderBy('id')
                ->get(['id', 'name_ar'])
                ->map(fn (Branch $branch) => ['id' => (int) $branch->getKey(), 'name_ar' => (string) $branch->name_ar])
                ->all(),
            'dashboard' => $data,
            'estimates' => $this->estimates->draftsInPeriod($businessModel, $from, $to, $branchId),
        ];

        if ($request->wantsJson()) {
            return response()->json($props);
        }

        return Inertia::render('Business/Dashboard/Show', $props);
    }
}
