<?php

declare(strict_types=1);

namespace App\Modules\Business\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Business\Actions\CreateRecurringExpenseAction;
use App\Modules\Business\Actions\SetRecurringExpenseStatusAction;
use App\Modules\Business\Actions\UpdateRecurringExpenseAction;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\Expense;
use App\Modules\Business\Models\RecurringExpense;
use App\Modules\Business\Requests\RecurringExpenseRequest;
use App\Modules\Business\Requests\SetRecurringExpenseStatusRequest;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Parties\Models\Supplier;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Recurring expense templates (F9.3, E9.6). A template is the
 * authorisation for its generated expenses; edits apply to
 * future occurrences only, and resuming never backfills the
 * occurrences missed while paused.
 */
final class RecurringExpensesController extends Controller
{
    use ResolvesBusiness;

    public function __construct(private readonly PermissionService $permissions) {}

    public function index(int $business): Response
    {
        $business = $this->accessibleBusiness($business);
        $this->authorizeView($business);

        $templates = RecurringExpense::query()
            ->where('business_id', $business->getKey())
            ->with(['category:id,code,name_ar,name_en', 'supplier:id,name', 'branch:id,name_ar'])
            ->withCount('expenses')
            ->orderByDesc('id')
            ->paginate(15);

        return Inertia::render('Business/RecurringExpenses/Index', [
            'business' => ['id' => $business->getKey(), 'name' => $business->name],
            'templates' => $templates,
            'canManage' => $this->canManage($business),
        ]);
    }

    public function create(int $business): Response
    {
        $business = $this->accessibleBusiness($business);
        $this->authorizeManage($business);

        return Inertia::render('Business/RecurringExpenses/Create', [
            'business' => ['id' => $business->getKey(), 'name' => $business->name, 'currency' => $business->base_currency],
            'categories' => $this->categoryOptions($business),
            'branches' => $business->branches()->select(['id', 'name_ar'])->orderBy('name_ar')->get(),
            'suppliers' => Supplier::query()->where('business_id', $business->getKey())->select(['id', 'name'])->orderBy('name')->get(),
        ]);
    }

    public function store(RecurringExpenseRequest $request, int $business): RedirectResponse
    {
        $business = $this->accessibleBusiness($business);
        $this->authorizeManage($business);

        $template = app(CreateRecurringExpenseAction::class)(
            $business, $this->templateData($request), $request->user(),
        );

        return redirect()->route('businesses.recurring-expenses.show', [$business, $template]);
    }

    public function show(int $business, int $recurring): Response
    {
        $business = $this->accessibleBusiness($business);
        $this->authorizeView($business);

        $template = $this->templateFor($business, $recurring);
        $template->load(['category:id,code,name_ar,name_en', 'supplier:id,name', 'branch:id,name_ar', 'creator:id,name']);

        $generated = Expense::query()
            ->where('business_id', $business->getKey())
            ->where('recurring_expense_id', $template->getKey())
            ->with(['category:id,code,name_ar,name_en'])
            ->orderByDesc('occurrence_date')
            ->orderByDesc('id')
            ->paginate(15);

        return Inertia::render('Business/RecurringExpenses/Show', [
            'business' => ['id' => $business->getKey(), 'name' => $business->name],
            'template' => $template,
            'generated' => $generated,
            'canManage' => $this->canManage($business),
        ]);
    }

    public function edit(int $business, int $recurring): Response
    {
        $business = $this->accessibleBusiness($business);
        $this->authorizeManage($business);

        $template = $this->templateFor($business, $recurring);

        return Inertia::render('Business/RecurringExpenses/Edit', [
            'business' => ['id' => $business->getKey(), 'name' => $business->name, 'currency' => $business->base_currency],
            'template' => $template,
            'categories' => $this->categoryOptions($business),
            'branches' => $business->branches()->select(['id', 'name_ar'])->orderBy('name_ar')->get(),
            'suppliers' => Supplier::query()->where('business_id', $business->getKey())->select(['id', 'name'])->orderBy('name')->get(),
        ]);
    }

    public function update(RecurringExpenseRequest $request, int $business, int $recurring): RedirectResponse
    {
        $business = $this->accessibleBusiness($business);
        $this->authorizeManage($business);

        $template = $this->templateFor($business, $recurring);

        app(UpdateRecurringExpenseAction::class)(
            $business, $template, $this->templateData($request), $request->user(),
        );

        return redirect()->route('businesses.recurring-expenses.show', [$business, $template]);
    }

    public function setStatus(SetRecurringExpenseStatusRequest $request, int $business, int $recurring): RedirectResponse
    {
        $business = $this->accessibleBusiness($business);
        $this->authorizeManage($business);

        $template = $this->templateFor($business, $recurring);

        app(SetRecurringExpenseStatusAction::class)(
            $business, $template, (string) $request->input('status'), $request->user(),
        );

        return redirect()->route('businesses.recurring-expenses.show', [$business, $template]);
    }

    private function templateFor(Business $business, int $recurring): RecurringExpense
    {
        return RecurringExpense::query()
            ->where('business_id', $business->getKey())
            ->where('id', $recurring)
            ->firstOrFail();
    }

    /** @return array<string, mixed> */
    private function templateData(RecurringExpenseRequest $request): array
    {
        return [
            'gl_account_id' => (int) $request->input('gl_account_id'),
            'branch_id' => $request->input('branch_id') !== null ? (int) $request->input('branch_id') : null,
            'supplier_id' => $request->input('supplier_id') !== null ? (int) $request->input('supplier_id') : null,
            'amount' => (string) $request->input('amount'),
            'tax_amount' => $request->input('tax_amount') !== null ? (string) $request->input('tax_amount') : '0.0000',
            'frequency' => (string) $request->input('frequency'),
            'interval' => $request->input('interval') !== null ? (int) $request->input('interval') : 1,
            'next_due_at' => (string) $request->input('next_due_at'),
            'ends_at' => $request->input('ends_at') !== null ? (string) $request->input('ends_at') : null,
            'notes' => $request->input('notes'),
        ];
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
