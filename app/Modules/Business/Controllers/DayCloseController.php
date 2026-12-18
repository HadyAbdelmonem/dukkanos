<?php

declare(strict_types=1);

namespace App\Modules\Business\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\DayClose;
use App\Modules\Business\Models\DayCloseLine;
use App\Modules\Business\Requests\LockDayCloseRequest;
use App\Modules\Business\Requests\RecordActualsRequest;
use App\Modules\Business\Requests\StoreDayCloseRequest;
use App\Modules\Business\Services\DayCloseService;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Business\Support\DayCloseCategory;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * End-of-day close (F9.8, E9.13/E9.14): the closing history, the
 * per-account summary with drill-down to the movement ledger, the
 * counted/statement actuals, the day lock, the printable A4 and
 * the CSV export. Nothing here posts — the close is a report plus
 * a lock; every money move runs inside its own action.
 */
final class DayCloseController extends Controller
{
    use ResolvesBusiness;

    public function __construct(
        private readonly PermissionService $permissions,
        private readonly DayCloseService $dayCloses,
    ) {}

    public function index(Request $request, int $business): Response
    {
        $businessModel = $this->accessibleBusiness($business);
        $this->authorizeView($businessModel);

        // Batch D: period/status filters + pagination.
        $query = DayClose::query()
            ->where('business_id', $businessModel->getKey())
            ->with(['lockedBy:id,name', 'lines:id,day_close_id']);

        if ($request->filled('status') && in_array($request->string('status')->toString(), DayClose::STATUSES, true)) {
            $query->where('status', $request->string('status')->toString());
        }

        if ($request->filled('date_from')) {
            $query->whereDate('date', '>=', (string) $request->input('date_from'));
        }

        if ($request->filled('date_to')) {
            $query->whereDate('date', '<=', (string) $request->input('date_to'));
        }

        $closes = $query->orderByDesc('date')->paginate(15)->withQueryString();

        return Inertia::render('Business/DayCloses/Index', [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'today' => CarbonImmutable::now($businessModel->timezone ?: 'Africa/Cairo')->toDateString(),
            'canLock' => $this->canLock($businessModel),
            'filters' => $request->only(['status', 'date_from', 'date_to']),
            'closes' => $closes->through(fn (DayClose $close) => [
                'id' => $close->getKey(),
                'date' => $close->dateString(),
                'status' => $close->status,
                'locked_by' => $close->lockedBy?->name,
                'locked_at' => $close->locked_at?->toDateTimeString(),
                'note' => $close->note,
                'accounts_count' => $close->lines->count(),
            ]),
        ]);
    }

    public function show(int $business, int $close): Response
    {
        $businessModel = $this->accessibleBusiness($business);
        $this->authorizeView($businessModel);

        $closeModel = $this->closeInBusiness((int) $businessModel->getKey(), $close);
        $closeModel->load(['lines.cashAccount:id,name_ar,name_en,currency,type,branch_id', 'lockedBy:id,name']);

        $drift = $closeModel->isLocked() ? $this->dayCloses->recomputeDrift($closeModel) : [];
        $hasDrift = collect($drift)->contains(fn (array $row) => $row['drift'] !== '0.0000');

        return Inertia::render('Business/DayCloses/Show', [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'close' => [
                'id' => $closeModel->getKey(),
                'date' => $closeModel->dateString(),
                'status' => $closeModel->status,
                'locked_by' => $closeModel->lockedBy?->name,
                'locked_at' => $closeModel->locked_at?->toDateTimeString(),
                'note' => $closeModel->note,
            ],
            'canLock' => $this->canLock($businessModel),
            'hasDrift' => $hasDrift,
            'drift' => $drift,
            'lines' => $closeModel->lines->map(function ($line) use ($businessModel, $closeModel) {
                /** @var DayCloseLine $line */
                $categories = [];

                foreach ((array) $line->categories as $category => $total) {
                    if ($total === '0.0000') {
                        continue;
                    }

                    $categories[] = [
                        'category' => $category,
                        'total' => $total,
                        'drill_down_url' => $this->drillDownUrl($businessModel, $line, $closeModel, (string) $category),
                    ];
                }

                return [
                    'id' => $line->getKey(),
                    'cash_account' => [
                        'id' => $line->cash_account_id,
                        'name_ar' => $line->cashAccount?->name_ar,
                        'name_en' => $line->cashAccount?->name_en,
                        'currency' => $line->cashAccount?->currency,
                        'type' => $line->cashAccount?->type,
                    ],
                    'opening_balance' => (string) $line->opening_balance,
                    'expected_close' => (string) $line->expected_close,
                    'actual_close' => $line->actual_close === null ? null : (string) $line->actual_close,
                    'variance' => $line->variance === null ? null : (string) $line->variance,
                    'categories' => $categories,
                ];
            })->all(),
        ]);
    }

    public function store(StoreDayCloseRequest $request, int $business): JsonResponse|RedirectResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        $this->authorizeLock($businessModel);

        $date = (string) $request->validated()['date'];
        $today = CarbonImmutable::now($businessModel->timezone ?: 'Africa/Cairo')->toDateString();

        if ($date > $today) {
            throw ValidationException::withMessages(['date' => trans('day_close.date_future')]);
        }

        $close = $this->dayCloses->createOrRefresh($businessModel, $date, $this->user());

        return $this->respond(
            $request,
            ['close' => ['id' => $close->getKey(), 'date' => $close->dateString(), 'status' => $close->status]],
            201,
            'businesses.day-closes.show',
            ['close' => $close->getKey()],
        );
    }

    public function recordActuals(RecordActualsRequest $request, int $business, int $close): JsonResponse|RedirectResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        $this->authorizeLock($businessModel);

        $closeModel = $this->closeInBusiness((int) $businessModel->getKey(), $close);

        /** @var array<int, array{cash_account_id: int, actual_close: string|null}> $rows */
        $rows = $request->validated()['actuals'];
        $actuals = [];

        foreach ($rows as $row) {
            $actuals[(int) $row['cash_account_id']] = $row['actual_close'] ?? null;
        }

        $updated = $this->dayCloses->recordActuals($closeModel, $actuals, $this->user());

        return $this->respond(
            $request,
            ['close' => ['id' => $updated->getKey(), 'date' => $updated->dateString(), 'status' => $updated->status]],
            200,
            'businesses.day-closes.show',
            ['close' => $updated->getKey()],
        );
    }

    public function lock(LockDayCloseRequest $request, int $business, int $close): JsonResponse|RedirectResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        $this->authorizeLock($businessModel);

        $closeModel = $this->closeInBusiness((int) $businessModel->getKey(), $close);
        $locked = $this->dayCloses->lock($closeModel, $request->validated()['note'] ?? null, $this->user());

        return $this->respond(
            $request,
            ['close' => ['id' => $locked->getKey(), 'date' => $locked->dateString(), 'status' => $locked->status]],
            200,
            'businesses.day-closes.show',
            ['close' => $locked->getKey()],
        );
    }

    /**
     * The day close as a PDF, from the same view as the print page.
     */
    public function pdf(int $business, int $close): \Symfony\Component\HttpFoundation\BinaryFileResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        $this->authorizeView($businessModel);

        $closeModel = $this->closeInBusiness((int) $businessModel->getKey(), $close);
        $closeModel->load(['lines.cashAccount:id,name_ar,name_en,currency,type,branch_id', 'lockedBy:id,name']);

        $varianceTotal = 0.0;
        $categoryTotals = [];

        foreach ($closeModel->lines as $line) {
            $varianceTotal += (float) $line->variance;

            foreach ((array) $line->categories as $key => $total) {
                $categoryTotals[$key] = ($categoryTotals[$key] ?? 0.0) + (float) $total;
            }
        }

        $html = view('business.day-closes.print', [
            'business' => $businessModel,
            'close' => $closeModel,
            'lines' => $closeModel->lines,
            'categoryTotals' => $categoryTotals,
            'settings' => $businessModel->settings()->firstOrFail(),
            'totalsForWords' => $varianceTotal,
            'hideWords' => true,
            'pdf' => true,
        ])->render();

        $path = app(\App\Modules\Business\Services\DocumentPdfService::class)->render($html);

        return response()
            ->download($path, 'day-close-'.$closeModel->dateString().'.pdf', ['Content-Type' => 'application/pdf'])
            ->deleteFileAfterSend(true);
    }
    public function print(int $business, int $close): View
    {
        $businessModel = $this->accessibleBusiness($business);
        $this->authorizeView($businessModel);

        $closeModel = $this->closeInBusiness((int) $businessModel->getKey(), $close);
        $closeModel->load(['lines.cashAccount:id,name_ar,name_en,currency,type,branch_id', 'lockedBy:id,name']);

        $varianceTotal = 0.0;
        $categoryTotals = [];

        foreach ($closeModel->lines as $line) {
            $varianceTotal += (float) $line->variance;

            foreach ((array) $line->categories as $key => $total) {
                $categoryTotals[$key] = ($categoryTotals[$key] ?? 0.0) + (float) $total;
            }
        }

        return view('business.day-closes.print', [
            'business' => $businessModel,
            'close' => $closeModel,
            'lines' => $closeModel->lines,
            'categoryTotals' => $categoryTotals,
            'settings' => $businessModel->settings()->firstOrFail(),
            'totalsForWords' => $varianceTotal,
            'hideWords' => true,
        ]);
    }

    public function export(int $business, int $close): StreamedResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        $this->authorizeView($businessModel);

        $closeModel = $this->closeInBusiness((int) $businessModel->getKey(), $close);
        $closeModel->load(['lines.cashAccount:id,name_ar,currency,type']);

        $filename = "day-close-{$closeModel->dateString()}.csv";

        return response()->streamDownload(function () use ($closeModel): void {
            $out = fopen('php://output', 'w');

            if ($out === false) {
                return;
            }

            fputcsv($out, ['account', 'currency', 'type', 'category', 'amount', 'opening_balance', 'expected_close', 'actual_close', 'variance']);

            foreach ($closeModel->lines as $line) {
                /** @var DayCloseLine $line */
                $accountName = (string) ($line->cashAccount->name_ar ?? $line->cash_account_id);

                foreach ((array) $line->categories as $category => $total) {
                    fputcsv($out, [
                        $accountName,
                        (string) $line->cashAccount?->currency,
                        (string) $line->cashAccount?->type,
                        $category,
                        $total,
                        (string) $line->opening_balance,
                        (string) $line->expected_close,
                        $line->actual_close === null ? '' : (string) $line->actual_close,
                        $line->variance === null ? '' : (string) $line->variance,
                    ]);
                }
            }

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    private function closeInBusiness(int $businessId, int $closeId): DayClose
    {
        return DayClose::query()
            ->where('business_id', $businessId)
            ->where('id', $closeId)
            ->firstOrFail();
    }

    /** One category total drills down to the filtered movement ledger (E9.14). */
    private function drillDownUrl(Business $businessModel, DayCloseLine $line, DayClose $close, string $category): string
    {
        // The sales-receipts / collections split is by allocation
        // date, not by movement type (both are customer_collection),
        // so those two categories drill down by category and the
        // search resolves them through the day-close service.
        $params = [
            'account_id' => $line->cash_account_id,
            'date_from' => $close->dateString(),
            'date_to' => $close->dateString(),
        ];

        if (in_array($category, [DayCloseCategory::SALES_RECEIPTS, DayCloseCategory::COLLECTIONS], true)) {
            $params['category'] = $category;
        } else {
            $params['movement_type'] = implode(',', DayCloseCategory::movementTypesFor($category));
        }

        return "/businesses/{$businessModel->getKey()}/cash/search?".http_build_query($params);
    }

    private function authorizeView(Business $business): void
    {
        abort_unless($this->permissions->userCan($this->user(), $business, 'day_close.view'), 403);
    }

    private function authorizeLock(Business $business): void
    {
        abort_unless($this->canLock($business), 403);
    }

    private function canLock(Business $business): bool
    {
        return $this->permissions->userCan($this->user(), $business, 'day_close.lock');
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $params
     */
    private function respond(Request $request, array $data, int $status, string $route, array $params): JsonResponse|RedirectResponse
    {
        if ($request->wantsJson()) {
            return response()->json($data, $status);
        }

        return redirect()->route($route, array_merge(['business' => $request->route('business')], $params));
    }
}
