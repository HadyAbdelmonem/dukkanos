<?php

declare(strict_types=1);

namespace App\Modules\Business\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Business\Actions\CancelExpenseAction;
use App\Modules\Business\Actions\CreateExpenseAction;
use App\Modules\Business\Actions\PayExpenseAction;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\CashAccountMovement;
use App\Modules\Business\Models\Expense;
use App\Modules\Business\Requests\AttachmentUploadRequest;
use App\Modules\Business\Requests\CancelExpenseRequest;
use App\Modules\Business\Requests\PayExpenseRequest;
use App\Modules\Business\Requests\StoreExpenseRequest;
use App\Modules\Business\Services\AttachmentService;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Projects\Models\Project;
use App\Shared\Attribution\AttributionPresenter;
use App\Shared\Dates\BusinessTime;
use Brick\Math\BigDecimal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Expenses (F9.3, E9.5): the expense IS the accrual — creating
 * one posts Dr category / Cr expense_payables at once — and a
 * payment settles that payable from ONE explicit account. The
 * status is derived from the movement ledger, never a stored
 * counter. An accrued expense cannot be edited; it can only be
 * cancelled while unpaid (its accrual reversed, the row kept).
 */
final class ExpensesController extends Controller
{
    use ResolvesBusiness;

    public function __construct(
        private readonly PermissionService $permissions,
        private readonly AttachmentService $attachments,
    ) {}

    public function index(Request $request, int $business): Response
    {
        $business = $this->accessibleBusiness($business);
        $this->authorizeView($business);

        $query = Expense::query()
            ->where('business_id', $business->getKey())
            ->with(['category:id,code,name_ar,name_en', 'supplier:id,name', 'branch:id,name_ar', 'recurring:id,recurring_number']);

        // Batch D: free-text search over number/notes/supplier/category.
        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));
            $query->where(function ($sub) use ($search): void {
                $sub->where('expense_number', 'like', '%'.$search.'%')
                    ->orWhere('notes', 'like', '%'.$search.'%')
                    ->orWhereHas('supplier', fn ($supplier) => $supplier->where('name', 'like', '%'.$search.'%'))
                    ->orWhereHas('category', fn ($category) => $category->where('name_ar', 'like', '%'.$search.'%')->orWhere('name_en', 'like', '%'.$search.'%'));
            });
        }

        if ($request->filled('status') && in_array($request->string('status')->toString(), Expense::STATUSES, true)) {
            $query->where('status', $request->string('status')->toString());
        }

        if ($request->filled('gl_account_id')) {
            $query->where('gl_account_id', (int) $request->input('gl_account_id'));
        }

        if ($request->filled('branch_id')) {
            $query->where('branch_id', (int) $request->input('branch_id'));
        }

        if ($request->filled('supplier_id')) {
            $query->where('supplier_id', (int) $request->input('supplier_id'));
        }

        if ($request->filled('date_from')) {
            $query->whereDate('incurred_at', '>=', (string) $request->input('date_from'));
        }

        if ($request->filled('date_to')) {
            $query->whereDate('incurred_at', '<=', (string) $request->input('date_to'));
        }

        $expenses = $query->orderByDesc('incurred_at')->orderByDesc('id')->paginate(15)->withQueryString();

        $paidByExpense = $this->paidMap($business, $expenses->getCollection());

        $expenses->getCollection()->transform(fn (Expense $expense) => $this->expenseRow($expense, $paidByExpense));

        return Inertia::render('Business/Expenses/Index', [
            'business' => ['id' => $business->getKey(), 'name' => $business->name],
            'expenses' => $expenses,
            'filters' => $request->only(['search', 'status', 'gl_account_id', 'branch_id', 'supplier_id', 'date_from', 'date_to']),
            'categories' => $this->categoryOptions($business),
            'branches' => $business->branches()->select(['id', 'name_ar'])->orderBy('name_ar')->get(),
            'suppliers' => Supplier::query()->where('business_id', $business->getKey())->select(['id', 'name'])->orderBy('name')->get(),
            'canManage' => $this->canManage($business),
        ]);
    }

    public function create(int $business): Response
    {
        $business = $this->accessibleBusiness($business);
        $this->authorizeManage($business);

        return Inertia::render('Business/Expenses/Create', [
            'business' => ['id' => $business->getKey(), 'name' => $business->name, 'currency' => $business->base_currency],
            'categories' => $this->categoryOptions($business),
            'branches' => $business->branches()->select(['id', 'name_ar'])->orderBy('name_ar')->get(),
            'suppliers' => Supplier::query()->where('business_id', $business->getKey())->select(['id', 'name'])->orderBy('name')->get(),
            'payAccounts' => $this->payAccountOptions($business),
            // Batch D: active projects for the project field
            // (project_id was accepted but never offered, and
            // store() dropped it).
            'projects' => Project::query()
                ->where('business_id', $business->getKey())
                ->where('status', Project::STATUS_ACTIVE)
                ->orderBy('name')
                ->get(['id', 'code', 'name'])
                ->map(fn (Project $project) => ['id' => $project->getKey(), 'code' => $project->code, 'name' => $project->name])
                ->all(),
        ]);
    }

    public function store(StoreExpenseRequest $request, int $business): RedirectResponse
    {
        $business = $this->accessibleBusiness($business);
        $this->authorizeManage($business);

        $expense = app(CreateExpenseAction::class)(
            $business,
            [
                'gl_account_id' => (int) $request->input('gl_account_id'),
                'branch_id' => $request->input('branch_id') !== null ? (int) $request->input('branch_id') : null,
                'supplier_id' => $request->input('supplier_id') !== null ? (int) $request->input('supplier_id') : null,
                'project_id' => $request->input('project_id') !== null ? (int) $request->input('project_id') : null,
                'total_amount' => (string) $request->input('total_amount'),
                'tax_amount' => $request->input('tax_amount') !== null ? (string) $request->input('tax_amount') : '0.0000',
                'incurred_at' => (string) $request->input('incurred_at'),
                'notes' => $request->input('notes'),
                'pay_now' => $request->input('pay_now') !== null ? [
                    'cash_account_id' => (int) $request->input('pay_now.cash_account_id'),
                    'amount' => (string) $request->input('pay_now.amount'),
                ] : null,
            ],
            $request->user(),
        );

        // Batch D: optional receipt attachment at create time.
        if ($request->hasFile('attachment')) {
            $this->attachments->store($business, $expense, $request->file('attachment'), $request->user());
        }

        return redirect()->route('businesses.expenses.show', [$business, $expense]);
    }

    public function show(int $business, int $expense): Response
    {
        $business = $this->accessibleBusiness($business);
        $this->authorizeView($business);

        $expense = $this->expenseFor($business, $expense);
        $expense->load(['category:id,code,name_ar,name_en', 'supplier:id,name', 'branch:id,name_ar', 'creator:id,name', 'canceller:id,name', 'recurring:id,recurring_number']);

        $paid = $expense->paidAmount();

        $payments = CashAccountMovement::query()
            ->where('business_id', $business->getKey())
            ->where('source_type', 'expense')
            ->where('source_id', (string) $expense->getKey())
            ->where('movement_type', 'expense_payout')
            ->with('account:id,name_ar,name_en,currency')
            ->orderByDesc('id')
            ->get()
            ->map(fn (CashAccountMovement $movement) => [
                'id' => $movement->getKey(),
                'movement_number' => $movement->movement_number,
                'amount' => (string) BigDecimal::of((string) $movement->signed_amount)->negated()->toScale(4),
                'currency' => $movement->currency,
                'account' => $movement->account !== null ? $movement->account->name_ar : null,
                'transaction_at' => $movement->transaction_at->format('Y-m-d H:i'),
                'status' => $movement->posting_status,
            ]);

        $attachments = $expense->attachments()->with('uploader:id,name')->orderByDesc('id')->get()
            ->map(fn ($row) => [
                'id' => $row->getKey(),
                'original_name' => $row->original_name,
                'mime_type' => $row->mime_type,
                'size' => $row->size,
                'uploaded_by' => $row->uploader !== null ? $row->uploader->name : null,
                'created_at' => BusinessTime::wall($row->created_at),
                'download_url' => $this->attachments->downloadUrl($row),
            ]);

        return Inertia::render('Business/Expenses/Show', [
            'business' => ['id' => $business->getKey(), 'name' => $business->name, 'currency' => $business->base_currency],
            'attribution' => AttributionPresenter::for($expense, $business),
            'expense' => $this->expenseRow($expense, [(int) $expense->getKey() => $paid]),
            'paid' => $paid,
            'remaining' => $expense->remainingAmount(),
            'net' => $expense->netAmount(),
            'payments' => $payments,
            'attachments' => $attachments,
            'accrualJournal' => $this->journalRow($expense->accrualJournal),
            'cancelJournal' => $this->journalRow($expense->cancelJournal),
            'payAccounts' => $this->payAccountOptions($business),
            'canManage' => $this->canManage($business),
        ]);
    }

    public function pay(PayExpenseRequest $request, int $business, int $expense): RedirectResponse
    {
        $business = $this->accessibleBusiness($business);
        $this->authorizeManage($business);

        $expense = $this->expenseFor($business, $expense);

        app(PayExpenseAction::class)(
            $business, $expense,
            [
                'cash_account_id' => (int) $request->input('cash_account_id'),
                'amount' => (string) $request->input('amount'),
            ],
            $request->user(),
        );

        return redirect()->route('businesses.expenses.show', [$business, $expense]);
    }

    public function cancel(CancelExpenseRequest $request, int $business, int $expense): RedirectResponse
    {
        $business = $this->accessibleBusiness($business);
        $this->authorizeManage($business);

        $expense = $this->expenseFor($business, $expense);

        app(CancelExpenseAction::class)(
            $business, $expense, (string) $request->input('reason'), $request->user(),
        );

        return redirect()->route('businesses.expenses.show', [$business, $expense]);
    }

    public function attach(AttachmentUploadRequest $request, int $business, int $expense): RedirectResponse
    {
        $business = $this->accessibleBusiness($business);
        $this->authorizeManage($business);

        $expense = $this->expenseFor($business, $expense);

        $this->attachments->store($business, $expense, $request->file('file'), $request->user());

        return redirect()->route('businesses.expenses.show', [$business, $expense]);
    }

    private function expenseFor(Business $business, int $expense): Expense
    {
        return Expense::query()
            ->where('business_id', $business->getKey())
            ->where('id', $expense)
            ->firstOrFail();
    }

    /** @return array<int, array{id: int, code: string, name_ar: string, name_en: string}> */
    private function categoryOptions(Business $business): array
    {
        return ChartOfAccount::query()
            ->where('business_id', $business->getKey())
            ->where('account_type', ChartOfAccount::TYPE_EXPENSE)
            ->where('is_active', true)
            ->select(['id', 'code', 'name_ar', 'name_en'])
            ->orderBy('code')
            ->get()
            ->map(fn (ChartOfAccount $account) => [
                'id' => $account->getKey(),
                'code' => $account->code,
                'name_ar' => $account->name_ar,
                'name_en' => $account->name_en,
            ])
            ->all();
    }

    /** @return array<int, array{id: int, name_ar: string, name_en: string, currency: string, type: string}> */
    private function payAccountOptions(Business $business): array
    {
        return CashAccount::query()
            ->where('business_id', $business->getKey())
            ->where('status', CashAccount::STATUS_ACTIVE)
            ->where('currency', $business->base_currency)
            ->whereIn('type', [CashAccount::TYPE_CASHBOX, CashAccount::TYPE_BANK, CashAccount::TYPE_INSTAPAY, CashAccount::TYPE_WALLET])
            ->select(['id', 'name_ar', 'name_en', 'currency', 'type'])
            ->orderBy('name_ar')
            ->get()
            ->map(fn (CashAccount $account) => [
                'id' => $account->getKey(),
                'name_ar' => $account->name_ar,
                'name_en' => $account->name_en,
                'currency' => $account->currency,
                'type' => $account->type,
            ])
            ->all();
    }

    /**
     * Paid amounts for a page of expenses in ONE query: the sum
     * of each expense's POSTED `expense_payout` movements. The
     * source_id column is a string — the ids are cast, the
     * SQLite TEXT pitfall (F9.1) applies here too.
     *
     * @param  Collection<int, Expense>  $expenses
     * @return array<int, string>
     */
    private function paidMap(Business $business, Collection $expenses): array
    {
        $ids = $expenses->map(fn (Expense $expense) => (string) $expense->getKey())->all();

        if ($ids === []) {
            return [];
        }

        /** @var Collection<int, string> $sums */
        $sums = CashAccountMovement::query()
            ->where('business_id', $business->getKey())
            ->where('source_type', 'expense')
            ->whereIn('source_id', $ids)
            ->where('movement_type', 'expense_payout')
            ->where('posting_status', CashAccountMovement::STATUS_POSTED)
            ->selectRaw('source_id, SUM(signed_amount) as total')
            ->groupBy('source_id')
            ->pluck('total', 'source_id');

        return $sums->mapWithKeys(fn ($total, $sourceId) => [
            (int) $sourceId => (string) BigDecimal::of((string) $total)->negated()->toScale(4),
        ])->all();
    }

    /**
     * @param  array<int, string>  $paidByExpense
     * @return array<string, mixed>
     */
    private function expenseRow(Expense $expense, array $paidByExpense): array
    {
        $paid = $paidByExpense[(int) $expense->getKey()] ?? '0.0000';

        return [
            'id' => $expense->getKey(),
            'expense_number' => $expense->expense_number,
            'incurred_at' => $expense->incurred_at->format('Y-m-d'),
            'category' => $expense->category !== null ? [
                'id' => $expense->category->getKey(),
                'code' => $expense->category->code,
                'name_ar' => $expense->category->name_ar,
                'name_en' => $expense->category->name_en,
            ] : null,
            'supplier' => $expense->supplier !== null ? [
                'id' => $expense->supplier->getKey(),
                'name' => $expense->supplier->name,
            ] : null,
            'project_id' => $expense->project_id,
            'branch' => $expense->branch !== null ? [
                'id' => $expense->branch->getKey(),
                'name_ar' => $expense->branch->name_ar,
            ] : null,
            'total_amount' => (string) $expense->total_amount,
            'tax_amount' => (string) $expense->tax_amount,
            'paid' => $paid,
            'remaining' => (string) BigDecimal::of((string) $expense->total_amount)->minus(BigDecimal::of($paid))->toScale(4),
            'currency' => $expense->currency,
            'status' => $expense->status,
            'notes' => $expense->notes,
            'recurring_number' => $expense->recurring !== null ? $expense->recurring->recurring_number : null,
            'occurrence_date' => $expense->occurrence_date !== null ? $expense->occurrence_date->format('Y-m-d') : null,
            'cancel_reason' => $expense->cancel_reason,
        ];
    }

    /** @return array{id: int, document_number: string}|null */
    private function journalRow(?JournalEntry $journal): ?array
    {
        if ($journal === null) {
            return null;
        }

        return [
            'id' => $journal->getKey(),
            'document_number' => $journal->document_number,
        ];
    }

    private function authorizeView(Business $business): void
    {
        abort_unless($this->permissions->userCan($this->user(), $business, 'expenses.view'), 403);
    }

    private function authorizeManage(Business $business): void
    {
        abort_unless($this->canManage($business), 403);
    }

    private function canManage(Business $business): bool
    {
        return $this->permissions->userCan($this->user(), $business, 'expenses.manage');
    }
}
