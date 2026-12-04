<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Accounting\Requests\ReconciliationRequest;
use App\Modules\Accounting\Services\ReconciliationService;
use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Business\Models\Branch;
use App\Modules\Business\Services\DayCloseService;
use App\Modules\Business\Services\PermissionService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Reconciliation center (F11.3, E11.3–E11.5): the live
 * sub-ledger vs GL tie-out by as-of Cairo day and branch,
 * plus the current-state exception checks. Read-only — the
 * page has no mutation action; a discrepancy is fixed
 * through the existing reversal/adjustment documents.
 */
final class ReconciliationController extends Controller
{
    use ResolvesBusiness;

    public function __construct(
        private readonly PermissionService $permissions,
        private readonly ReconciliationService $reconciliation,
        private readonly DayCloseService $dayClose,
    ) {}

    public function index(int $business, ReconciliationRequest $request): Response|JsonResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        abort_unless($this->permissions->userCan($this->user(), $businessModel, 'reports.view'), 403);

        $tz = $businessModel->timezone ?: 'Africa/Cairo';
        $today = CarbonImmutable::now($tz)->toDateString();
        $asOf = $request->validated('as_of') ?? $today;

        if ($asOf > $today) {
            throw ValidationException::withMessages([
                'as_of' => trans('reconciliation.as_of_future'),
            ]);
        }

        $branchId = $request->validated('branch_id');
        // Query params arrive as strings; the rule validates
        // the shape but does not cast.
        $branchId = $branchId === null ? null : (int) $branchId;
        $branch = null;
        if ($branchId !== null) {
            $branch = Branch::query()
                ->where('business_id', $businessModel->getKey())
                ->where('id', $branchId)
                ->first();
            abort_if($branch === null, 404);
        }

        [, $asOfEnd] = $this->dayClose->dayBounds($businessModel, $asOf);

        $result = $this->reconciliation->reconcile(
            $businessModel, $asOf, $asOfEnd, $branchId, $this->user(),
        );
        $exceptions = $this->reconciliation->exceptions($businessModel, $branchId);

        $branches = Branch::query()
            ->where('business_id', $businessModel->getKey())
            ->orderBy('id')
            ->get(['id', 'name_ar'])
            ->map(fn (Branch $branch) => ['id' => (int) $branch->getKey(), 'name_ar' => (string) $branch->name_ar])
            ->all();

        $props = [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'as_of' => $asOf,
            'branch_id' => $branchId,
            'branches' => $branches,
            'rows' => $result['rows'],
            'total_variance' => $result['total_variance'],
            'exceptions' => $exceptions,
            'note' => (string) trans('reconciliation.page_note'),
        ];

        if ($request->wantsJson()) {
            return response()->json($props);
        }

        return Inertia::render('Accounting/Reconciliation/Index', $props);
    }
}
