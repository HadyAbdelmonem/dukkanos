<?php

declare(strict_types=1);

namespace App\Modules\Business\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Business\Actions\ChargeStockShortageAction;
use App\Modules\Business\Actions\IssueAdvanceAction;
use App\Modules\Business\Actions\IssueCustodyAction;
use App\Modules\Business\Actions\RepayAdvanceAction;
use App\Modules\Business\Actions\ReturnCustodyAction;
use App\Modules\Business\Actions\SettleCustodyAction;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\EmployeeAdvance;
use App\Modules\Business\Models\EmployeeCustody;
use App\Modules\Business\Requests\ChargeStockShortageRequest;
use App\Modules\Business\Requests\IssueAdvanceRequest;
use App\Modules\Business\Requests\IssueCustodyRequest;
use App\Modules\Business\Requests\RepayAdvanceRequest;
use App\Modules\Business\Requests\ReturnCustodyRequest;
use App\Modules\Business\Requests\SettleCustodyRequest;
use App\Modules\Business\Services\EmployeeLedgerService;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\StockCount;
use App\Modules\Inventory\Models\StockCountLine;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Employee custody & advances (F9.7, E9.11/E9.12): per-employee
 * balances, the chronological statement, custody issue /
 * settle / return, advance issue / repayment, and stock
 * shortage charging. Nothing here posts — every money move
 * runs inside its action, in the same transaction as the
 * document row.
 */
final class CustodyController extends Controller
{
    use ResolvesBusiness;

    public function __construct(
        private readonly PermissionService $permissions,
        private readonly EmployeeLedgerService $ledger,
    ) {}

    public function index(Request $request, int $business): Response
    {
        $businessModel = $this->accessibleBusiness($business);
        $this->authorizeView($businessModel);

        $today = CarbonImmutable::now($businessModel->timezone)->toDateString();
        $alertDays = (int) ($businessModel->settings()->value('old_custody_alert_days') ?? 30);
        $alertDate = CarbonImmutable::parse($today)->subDays($alertDays)->toDateString();

        $rows = [];

        foreach ($this->ledger->employeeIds($businessModel) as $employeeId) {
            $employee = User::query()->find($employeeId);

            if ($employee === null) {
                continue;
            }

            $custodyBalance = $this->ledger->custodyBalance($businessModel, $employee);
            $advanceBalance = $this->ledger->advanceBalance($businessModel, $employee);
            $shortageBalance = $this->ledger->shortageBalance($businessModel, $employee);

            $rows[] = [
                'employee' => ['id' => $employee->getKey(), 'name' => $employee->name],
                'custody_balance' => $custodyBalance,
                'advance_balance' => $advanceBalance,
                'shortage_balance' => $shortageBalance,
                // Batch D: the total is computed server-side
                // with decimal math, not Number() in the UI.
                'total_balance' => (string) BigDecimal::of($custodyBalance)
                    ->plus(BigDecimal::of($advanceBalance))
                    ->plus(BigDecimal::of($shortageBalance))
                    ->toScale(4),
            ];
        }

        $oldCustodies = EmployeeCustody::query()
            ->where('business_id', $businessModel->getKey())
            ->where('status', EmployeeCustody::STATUS_OPEN)
            ->whereDate('issued_date', '<', $alertDate)
            ->with('employee')
            ->orderBy('issued_date')
            ->get()
            ->map(fn (EmployeeCustody $custody) => [
                'id' => $custody->getKey(),
                'document_number' => $custody->document_number,
                'employee' => ['id' => $custody->employee_id, 'name' => $custody->employee?->name],
                'amount' => (string) $custody->amount,
                'remaining' => $custody->remainingAmount(),
                'issued_date' => $custody->issued_date->toDateString(),
                'age_days' => (int) CarbonImmutable::parse($custody->issued_date->toDateString())->diffInDays(CarbonImmutable::parse($today)),
            ])
            ->all();

        // Batch D: employee search + pagination over the
        // computed balance rows.
        $search = trim((string) $request->query('search', ''));
        if ($search !== '') {
            $rows = array_values(array_filter(
                $rows,
                fn (array $row): bool => str_contains(mb_strtolower((string) $row['employee']['name']), mb_strtolower($search)),
            ));
        }

        $page = max(1, (int) $request->query('page', '1'));
        $paginatedRows = new LengthAwarePaginator(
            array_slice($rows, ($page - 1) * 15, 15),
            count($rows),
            15,
            $page,
            ['path' => $request->url(), 'query' => $request->query()],
        );

        return Inertia::render('Business/Custody/Index', [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'rows' => $paginatedRows,
            'filters' => ['search' => $search !== '' ? $search : null],
            'oldCustodies' => $oldCustodies,
            'alertDays' => $alertDays,
            'reconcile' => $this->ledger->reconcile($businessModel),
            'employees' => $this->employees($businessModel),
            'cashAccounts' => $this->cashAccounts($businessModel),
            'expenseCategories' => $this->expenseCategories($businessModel),
            'canManage' => $this->canManage($businessModel),
        ]);
    }

    public function employee(Request $request, int $business, int $user): Response
    {
        $businessModel = $this->accessibleBusiness($business);
        $this->authorizeView($businessModel);

        $employee = User::query()->where('id', $user)->firstOrFail();

        abort_unless(
            BusinessMember::query()->where('business_id', $businessModel->getKey())->where('user_id', $employee->getKey())->exists(),
            404,
        );

        // Batch D: optional period filter over the statement
        // and the custody/advance lists, plus pagination.
        $dateFrom = is_string($request->query('date_from')) ? $request->query('date_from') : null;
        $dateTo = is_string($request->query('date_to')) ? $request->query('date_to') : null;

        $statement = array_values(array_filter(
            $this->ledger->statement($businessModel, $employee),
            fn (array $row): bool => ($dateFrom === null || $row['date'] >= $dateFrom)
                && ($dateTo === null || $row['date'] <= $dateTo),
        ));

        $page = max(1, (int) $request->query('page', '1'));
        $paginatedStatement = new LengthAwarePaginator(
            array_slice($statement, ($page - 1) * 15, 15),
            count($statement),
            15,
            $page,
            ['path' => $request->url(), 'query' => $request->query()],
        );

        return Inertia::render('Business/Custody/Employee', [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'employee' => ['id' => $employee->getKey(), 'name' => $employee->name],
            'custodyBalance' => $this->ledger->custodyBalance($businessModel, $employee),
            'advanceBalance' => $this->ledger->advanceBalance($businessModel, $employee),
            'shortageBalance' => $this->ledger->shortageBalance($businessModel, $employee),
            'statement' => $paginatedStatement,
            'filters' => ['date_from' => $dateFrom, 'date_to' => $dateTo],
            'custodies' => EmployeeCustody::query()
                ->where('business_id', $businessModel->getKey())
                ->where('employee_id', $employee->getKey())
                ->when($dateFrom !== null, fn ($query) => $query->whereDate('issued_date', '>=', $dateFrom))
                ->when($dateTo !== null, fn ($query) => $query->whereDate('issued_date', '<=', $dateTo))
                ->orderByDesc('issued_date')
                ->paginate(15, ['*'], 'custodies_page')
                ->withQueryString()
                ->through(fn (EmployeeCustody $custody) => [
                    'id' => $custody->getKey(),
                    'document_number' => $custody->document_number,
                    'amount' => (string) $custody->amount,
                    'remaining' => $custody->remainingAmount(),
                    'status' => $custody->status,
                    'issued_date' => $custody->issued_date->toDateString(),
                ]),
            'advances' => EmployeeAdvance::query()
                ->where('business_id', $businessModel->getKey())
                ->where('employee_id', $employee->getKey())
                ->when($dateFrom !== null, fn ($query) => $query->whereDate('issued_date', '>=', $dateFrom))
                ->when($dateTo !== null, fn ($query) => $query->whereDate('issued_date', '<=', $dateTo))
                ->orderByDesc('issued_date')
                ->paginate(15, ['*'], 'advances_page')
                ->withQueryString()
                ->through(fn (EmployeeAdvance $advance) => [
                    'id' => $advance->getKey(),
                    'document_number' => $advance->document_number,
                    'amount' => (string) $advance->amount,
                    'remaining' => $advance->remainingAmount(),
                    'status' => $advance->status,
                    'issued_date' => $advance->issued_date->toDateString(),
                ]),
            'canManage' => $this->canManage($businessModel),
        ]);
    }

    public function show(int $business, int $custody): Response
    {
        $businessModel = $this->accessibleBusiness($business);
        $this->authorizeView($businessModel);

        $custodyModel = EmployeeCustody::query()
            ->where('business_id', $businessModel->getKey())
            ->where('id', $custody)
            ->with(['employee', 'account', 'settlements.category'])
            ->firstOrFail();

        return Inertia::render('Business/Custody/Show', [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'custody' => [
                'id' => $custodyModel->getKey(),
                'document_number' => $custodyModel->document_number,
                'employee' => ['id' => $custodyModel->employee_id, 'name' => $custodyModel->employee?->name],
                'account' => $custodyModel->account !== null
                    ? ['id' => $custodyModel->account->getKey(), 'name' => $custodyModel->account->name_ar]
                    : null,
                'amount' => (string) $custodyModel->amount,
                'settled_amount' => (string) $custodyModel->settled_amount,
                'returned_amount' => (string) $custodyModel->returned_amount,
                'remaining' => $custodyModel->remainingAmount(),
                'status' => $custodyModel->status,
                'issued_date' => $custodyModel->issued_date->toDateString(),
                'purpose' => $custodyModel->purpose,
                'notes' => $custodyModel->notes,
                'settlements' => $custodyModel->settlements->map(fn ($settlement) => [
                    'id' => $settlement->getKey(),
                    'amount' => (string) $settlement->amount,
                    'description' => $settlement->description,
                    'receipt_number' => $settlement->receipt_number,
                    'category' => $settlement->category !== null
                        ? ['code' => $settlement->category->code, 'name' => $settlement->category->name_ar]
                        : null,
                    'settled_at' => $settlement->settled_at->toDateString(),
                ])->all(),
            ],
            'expenseCategories' => $this->expenseCategories($businessModel),
            'canManage' => $this->canManage($businessModel),
        ]);
    }

    public function store(IssueCustodyRequest $request, int $business): JsonResponse|RedirectResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        $this->authorizeManage($businessModel);

        $custody = app(IssueCustodyAction::class)($businessModel, $request->validated(), $this->user());

        return $this->respond($request, $custody->toArray(), 201, 'businesses.custody.show', ['custody' => $custody->getKey()]);
    }

    public function settle(SettleCustodyRequest $request, int $business, int $custody): JsonResponse|RedirectResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        $this->authorizeManage($businessModel);

        $custodyModel = EmployeeCustody::query()
            ->where('business_id', $businessModel->getKey())
            ->where('id', $custody)
            ->firstOrFail();

        $data = $request->validated();
        $data['attachment'] = $request->file('attachment');

        $settlement = app(SettleCustodyAction::class)($businessModel, $custodyModel, $data, $this->user());

        return $this->respond($request, $settlement->toArray(), 201, 'businesses.custody.show', ['custody' => $custodyModel->getKey()]);
    }

    public function returnCustody(ReturnCustodyRequest $request, int $business, int $custody): JsonResponse|RedirectResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        $this->authorizeManage($businessModel);

        $custodyModel = EmployeeCustody::query()
            ->where('business_id', $businessModel->getKey())
            ->where('id', $custody)
            ->firstOrFail();

        $custodyModel = app(ReturnCustodyAction::class)($businessModel, $custodyModel, $request->validated(), $this->user());

        return $this->respond($request, $custodyModel->toArray(), 200, 'businesses.custody.show', ['custody' => $custodyModel->getKey()]);
    }

    public function storeAdvance(IssueAdvanceRequest $request, int $business): JsonResponse|RedirectResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        $this->authorizeManage($businessModel);

        $advance = app(IssueAdvanceAction::class)($businessModel, $request->validated(), $this->user());

        return $this->respond($request, $advance->toArray(), 201, 'businesses.custody.index', []);
    }

    public function repayAdvance(RepayAdvanceRequest $request, int $business, int $advance): JsonResponse|RedirectResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        $this->authorizeManage($businessModel);

        $advanceModel = EmployeeAdvance::query()
            ->where('business_id', $businessModel->getKey())
            ->where('id', $advance)
            ->firstOrFail();

        $repayment = app(RepayAdvanceAction::class)($businessModel, $advanceModel, $request->validated(), $this->user());

        return $this->respond($request, $repayment->toArray(), 201, 'businesses.custody.index', []);
    }

    public function createCharge(int $business): Response
    {
        $businessModel = $this->accessibleBusiness($business);
        $this->authorizeManage($businessModel);

        return Inertia::render('Business/Custody/ChargeShortage', [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'employees' => $this->employees($businessModel),
            'candidates' => $this->chargeCandidates($businessModel),
        ]);
    }

    public function storeCharge(ChargeStockShortageRequest $request, int $business): JsonResponse|RedirectResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        $this->authorizeManage($businessModel);

        $charge = app(ChargeStockShortageAction::class)($businessModel, $request->validated(), $this->user());

        return $this->respond($request, $charge->toArray(), 201, 'businesses.custody.index', []);
    }

    /**
     * Applied count lines with a real shortage that have not
     * been charged yet, each with its loss value cap
     * (|variance| × current average cost).
     *
     * @return list<array<string, mixed>>
     */
    private function chargeCandidates(Business $business): array
    {
        $businessId = (int) $business->getKey();

        $lines = StockCountLine::query()
            ->where('applied', true)
            ->where('variance', '<', '0')
            ->whereIn('stock_count_id', function ($query) use ($businessId) {
                $query->select('id')->from('stock_counts')
                    ->where('business_id', $businessId)
                    ->where('status', StockCount::STATUS_APPLIED);
            })
            ->whereNotIn('id', function ($query) use ($businessId) {
                $query->select('stock_count_line_id')->from('employee_shortage_charges')
                    ->where('business_id', $businessId);
            })
            ->with(['count', 'product'])
            ->orderByDesc('id')
            ->get();

        return $lines->map(function (StockCountLine $line) use ($businessId) {
            $balance = StockBalance::balanceFor(
                $businessId,
                (int) $line->count->warehouse_id,
                (int) $line->product_id,
                $line->variant_id,
            );

            $lossValue = BigDecimal::of((string) $line->variance)->abs()
                ->multipliedBy(BigDecimal::of((string) $balance->average_cost))
                ->toScale(4, RoundingMode::HalfUp);

            return [
                'stock_count_line_id' => $line->getKey(),
                'count_number' => $line->count->count_number,
                'product' => ['id' => $line->product_id, 'name' => $line->product?->name_ar],
                'variance' => (string) $line->variance,
                'average_cost' => (string) BigDecimal::of((string) $balance->average_cost)->toScale(4),
                'loss_value' => $lossValue->__toString(),
            ];
        })->all();
    }

    /** @return list<array{id: int, name: string}> */
    private function employees(Business $business): array
    {
        return User::query()
            ->whereIn('id', function ($query) use ($business) {
                $query->select('user_id')->from('business_members')
                    ->where('business_id', $business->getKey())
                    ->where('status', BusinessMember::STATUS_ACTIVE);
            })
            ->select(['id', 'name'])
            ->orderBy('name')
            ->get()
            ->map(fn (User $user) => ['id' => $user->getKey(), 'name' => $user->name])
            ->all();
    }

    /** @return list<array{id: int, name: string, type: string}> */
    private function cashAccounts(Business $business): array
    {
        return CashAccount::query()
            ->where('business_id', $business->getKey())
            ->where('status', CashAccount::STATUS_ACTIVE)
            ->where('currency', (string) $business->base_currency)
            ->whereIn('type', [CashAccount::TYPE_CASHBOX, CashAccount::TYPE_BANK])
            ->select(['id', 'name_ar', 'type'])
            ->orderBy('name_ar')
            ->get()
            ->map(fn (CashAccount $account) => [
                'id' => $account->getKey(),
                'name' => $account->name_ar,
                'type' => $account->type,
            ])
            ->all();
    }

    /** @return list<array{id: int, code: string, name: string}> */
    private function expenseCategories(Business $business): array
    {
        return ChartOfAccount::query()
            ->where('business_id', $business->getKey())
            ->where('is_active', true)
            ->where('code', '>=', '5200')
            ->where('code', '<', '5300')
            ->select(['id', 'code', 'name_ar'])
            ->orderBy('code')
            ->get()
            ->map(fn (ChartOfAccount $account) => [
                'id' => $account->getKey(),
                'code' => $account->code,
                'name' => $account->name_ar,
            ])
            ->all();
    }

    private function authorizeView(Business $business): void
    {
        abort_unless($this->permissions->userCan($this->user(), $business, 'custody.view'), 403);
    }

    private function authorizeManage(Business $business): void
    {
        abort_unless($this->canManage($business), 403);
    }

    private function canManage(Business $business): bool
    {
        return $this->permissions->userCan($this->user(), $business, 'custody.manage');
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
