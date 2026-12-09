<?php

declare(strict_types=1);

namespace App\Modules\Projects\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\Expense;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductUnit;
use App\Modules\Catalog\Models\Unit;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Parties\Models\Customer;
use App\Modules\Projects\Actions\AddBoqLineAction;
use App\Modules\Projects\Actions\CancelProjectAction;
use App\Modules\Projects\Actions\CloseProjectAction;
use App\Modules\Projects\Actions\CreateProjectAction;
use App\Modules\Projects\Actions\CreateQuotationFromBoqAction;
use App\Modules\Projects\Actions\DeleteBoqLineAction;
use App\Modules\Projects\Actions\HoldProjectAction;
use App\Modules\Projects\Actions\ResumeProjectAction;
use App\Modules\Projects\Actions\UpdateBoqLineAction;
use App\Modules\Projects\Actions\UpdateProjectAction;
use App\Modules\Projects\Models\Project;
use App\Modules\Projects\Models\ProjectBoqLine;
use App\Modules\Projects\Requests\StoreBoqLineRequest;
use App\Modules\Projects\Requests\StoreProjectRequest;
use App\Modules\Projects\Requests\UpdateBoqLineRequest;
use App\Modules\Projects\Requests\UpdateProjectRequest;
use App\Modules\Projects\Services\ProjectFulfillmentService;
use App\Modules\Projects\Services\ProjectStatementService;
use App\Modules\Sales\Models\Quotation;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Models\SalesReturn;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Projects (F15.2): list, create, show (BOQ + fulfillment +
 * statement + profitability), add BOQ lines, convert the BOQ
 * to a quotation, close, cancel. All require
 * `projects.manage` (owner/manager/accountant).
 */
final class ProjectController extends Controller
{
    use ResolvesBusiness;

    public function index(int $business, Request $request): Response
    {
        $businessModel = $this->accessibleBusiness($business);
        Gate::authorize('viewAny', [Project::class, $businessModel]);

        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', Rule::in(Project::STATUSES)],
            'customer_id' => ['nullable', 'integer', 'min:1'],
        ]);

        $search = isset($validated['search']) ? trim((string) $validated['search']) : '';
        $status = $validated['status'] ?? null;
        $customerId = isset($validated['customer_id']) ? (int) $validated['customer_id'] : null;

        $projects = Project::query()
            ->where('business_id', $businessModel->getKey())
            ->when($search !== '', fn ($query) => $query->where(fn ($inner) => $inner
                ->where('code', 'like', '%'.$search.'%')
                ->orWhere('name', 'like', '%'.$search.'%')
                ->orWhere('site_address', 'like', '%'.$search.'%')
                ->orWhereHas('customer', fn ($customer) => $customer->where('name', 'like', '%'.$search.'%'))))
            ->when($status !== null, fn ($query) => $query->where('status', $status))
            ->when($customerId !== null, fn ($query) => $query->where('customer_id', $customerId))
            ->with(['customer:id,name'])
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (Project $project): array => [
                'id' => $project->getKey(),
                'code' => $project->code,
                'name' => $project->name,
                'customer_id' => (int) $project->customer_id,
                'customer_name' => $project->customer->name,
                'site_address' => $project->site_address,
                'start_date' => $project->start_date?->toDateString(),
                'expected_end_date' => $project->expected_end_date?->toDateString(),
                'status' => $project->status,
            ]);

        return Inertia::render('Business/Projects/Index', [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'projects' => $projects,
            'filters' => [
                'search' => $search !== '' ? $search : null,
                'status' => $status,
                'customer_id' => $customerId,
            ],
            'customers' => $this->customerOptions((int) $businessModel->getKey()),
            'can_create' => Gate::allows('create', [Project::class, $businessModel]),
        ]);
    }

    public function create(int $business): Response
    {
        $businessModel = $this->accessibleBusiness($business);
        Gate::authorize('create', [Project::class, $businessModel]);

        return Inertia::render('Business/Projects/Create', [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'customers' => $this->customerOptions((int) $businessModel->getKey()),
        ]);
    }

    public function store(StoreProjectRequest $request, int $business): RedirectResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        Gate::authorize('create', [Project::class, $businessModel]);

        $project = app(CreateProjectAction::class)(
            $businessModel, $request->validated(), $request->user(),
        );

        return redirect()
            ->route('businesses.projects.show', [
                'business' => $businessModel->getKey(),
                'project' => $project->getKey(),
            ])
            ->with('success', __('projects.created'));
    }

    public function show(int $business, int $project): Response
    {
        $businessModel = $this->accessibleBusiness($business);
        $projectModel = $this->projectInBusiness((int) $businessModel->getKey(), $project);
        Gate::authorize('view', [Project::class, $businessModel, $projectModel]);

        $projectModel->load(['customer:id,name,phone', 'boqLines.product:id,name_ar', 'boqLines.unit:id,name_ar']);
        $fulfillment = app(ProjectFulfillmentService::class);
        $statement = app(ProjectStatementService::class)->statement($projectModel);

        // Profit data (COGS / profit / below-cost warning) is
        // absent — never zero — without sales.view_profit.
        $canViewProfit = app(PermissionService::class)
            ->userCan($this->user(), $businessModel, 'sales.view_profit');
        if (! $canViewProfit) {
            unset($statement['cogs'], $statement['profit']);
        }

        $boqTotal = BigDecimal::zero();
        $progress = [];
        foreach ($fulfillment->lineProgress($projectModel) as $row) {
            $line = $row['line'];
            $lineTotal = BigDecimal::of((string) $line->quantity)
                ->multipliedBy(BigDecimal::of((string) $line->unit_price))
                ->toScale(4, RoundingMode::HalfUp);
            $boqTotal = $boqTotal->plus($lineTotal);

            $entry = [
                'id' => $line->getKey(),
                'product_id' => $line->product_id !== null ? (int) $line->product_id : null,
                'description' => $line->description,
                'product_name' => $line->product?->name_ar,
                'unit_id' => $line->unit_id !== null ? (int) $line->unit_id : null,
                'unit_name' => $line->unit?->name_ar,
                'quantity' => (string) $line->quantity,
                'ordered' => $row['ordered'],
                'delivered' => $row['delivered'],
                'remaining' => $row['remaining'],
                'status' => $row['status'],
                'unit_price' => (string) $line->unit_price,
                'line_total' => (string) $lineTotal,
            ];
            if ($canViewProfit) {
                // Non-blocking warning only: below-cost
                // enforcement timing is pending the owner's
                // decision, so nothing is refused here.
                $entry['below_cost'] = $this->belowCost($businessModel, $line);
            }
            $progress[] = $entry;
        }

        return Inertia::render('Business/Projects/Show', [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'project' => [
                'id' => $projectModel->getKey(),
                'code' => $projectModel->code,
                'name' => $projectModel->name,
                'customer_id' => (int) $projectModel->customer_id,
                'customer_name' => $projectModel->customer->name,
                'customer_phone' => $projectModel->customer->phone,
                'site_address' => $projectModel->site_address,
                'start_date' => $projectModel->start_date?->toDateString(),
                'expected_end_date' => $projectModel->expected_end_date?->toDateString(),
                'status' => $projectModel->status,
                'notes' => $projectModel->notes,
            ],
            'boq' => $progress,
            'boq_total' => (string) $boqTotal->toScale(4, RoundingMode::HalfUp),
            'fulfillment' => $fulfillment->totals($projectModel),
            'statement' => $statement,
            'can_view_profit' => $canViewProfit,
            'customers' => $this->customerOptions((int) $businessModel->getKey()),
            'documents' => $this->linkedDocuments($businessModel, $projectModel),
            'products' => Product::query()->where('business_id', $businessModel->getKey())->orderBy('name_ar')->get(['id', 'name_ar'])->map(fn (Product $p): array => [
                'id' => (int) $p->getKey(),
                'name' => $p->name_ar,
            ])->all(),
            'units' => Unit::query()->where('business_id', $businessModel->getKey())->orderBy('name_ar')->get(['id', 'name_ar'])->map(fn (Unit $u): array => [
                'id' => (int) $u->getKey(),
                'name_ar' => $u->name_ar,
            ])->all(),
        ]);
    }

    public function addLine(StoreBoqLineRequest $request, int $business, int $project): RedirectResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        $projectModel = $this->projectInBusiness((int) $businessModel->getKey(), $project);
        Gate::authorize('addBoqLine', [Project::class, $businessModel, $projectModel]);

        app(AddBoqLineAction::class)(
            $businessModel, $projectModel, $request->validated(), $request->user(),
        );

        return redirect()
            ->route('businesses.projects.show', [
                'business' => $businessModel->getKey(),
                'project' => $projectModel->getKey(),
            ])
            ->with('success', __('projects.boq_line_added'));
    }

    public function fromBoq(int $business, int $project): RedirectResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        $projectModel = $this->projectInBusiness((int) $businessModel->getKey(), $project);
        Gate::authorize('fromBoq', [Project::class, $businessModel, $projectModel]);

        $quotation = app(CreateQuotationFromBoqAction::class)(
            $businessModel, $projectModel, [], $this->user(),
        );

        return redirect()
            ->route('businesses.sales.quotations.show', [
                'business' => $businessModel->getKey(),
                'quotation' => $quotation->getKey(),
            ])
            ->with('success', __('projects.quotation_created'));
    }

    public function close(int $business, int $project): RedirectResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        $projectModel = $this->projectInBusiness((int) $businessModel->getKey(), $project);
        Gate::authorize('close', [Project::class, $businessModel, $projectModel]);

        app(CloseProjectAction::class)($businessModel, $projectModel, $this->user());

        return redirect()
            ->route('businesses.projects.show', [
                'business' => $businessModel->getKey(),
                'project' => $projectModel->getKey(),
            ])
            ->with('success', __('projects.closed'));
    }

    public function cancel(int $business, int $project): RedirectResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        $projectModel = $this->projectInBusiness((int) $businessModel->getKey(), $project);
        Gate::authorize('cancel', [Project::class, $businessModel, $projectModel]);

        app(CancelProjectAction::class)($businessModel, $projectModel, $this->user());

        return redirect()
            ->route('businesses.projects.show', [
                'business' => $businessModel->getKey(),
                'project' => $projectModel->getKey(),
            ])
            ->with('success', __('projects.cancelled'));
    }

    public function update(UpdateProjectRequest $request, int $business, int $project): RedirectResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        $projectModel = $this->projectInBusiness((int) $businessModel->getKey(), $project);
        Gate::authorize('update', [Project::class, $businessModel, $projectModel]);

        app(UpdateProjectAction::class)(
            $businessModel, $projectModel, $request->validated(), $request->user(),
        );

        return redirect()
            ->route('businesses.projects.show', [
                'business' => $businessModel->getKey(),
                'project' => $projectModel->getKey(),
            ])
            ->with('success', __('projects.updated'));
    }

    public function updateLine(UpdateBoqLineRequest $request, int $business, int $project, int $line): RedirectResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        $projectModel = $this->projectInBusiness((int) $businessModel->getKey(), $project);
        Gate::authorize('updateBoqLine', [Project::class, $businessModel, $projectModel]);
        $lineModel = $this->lineInProject($projectModel, $line);

        app(UpdateBoqLineAction::class)(
            $businessModel, $projectModel, $lineModel, $request->validated(), $request->user(),
        );

        return redirect()
            ->route('businesses.projects.show', [
                'business' => $businessModel->getKey(),
                'project' => $projectModel->getKey(),
            ])
            ->with('success', __('projects.boq_line_updated'));
    }

    public function deleteLine(int $business, int $project, int $line): RedirectResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        $projectModel = $this->projectInBusiness((int) $businessModel->getKey(), $project);
        Gate::authorize('deleteBoqLine', [Project::class, $businessModel, $projectModel]);
        $lineModel = $this->lineInProject($projectModel, $line);

        app(DeleteBoqLineAction::class)(
            $businessModel, $projectModel, $lineModel, $this->user(),
        );

        return redirect()
            ->route('businesses.projects.show', [
                'business' => $businessModel->getKey(),
                'project' => $projectModel->getKey(),
            ])
            ->with('success', __('projects.boq_line_deleted'));
    }

    public function hold(int $business, int $project): RedirectResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        $projectModel = $this->projectInBusiness((int) $businessModel->getKey(), $project);
        Gate::authorize('hold', [Project::class, $businessModel, $projectModel]);

        app(HoldProjectAction::class)($businessModel, $projectModel, $this->user());

        return redirect()
            ->route('businesses.projects.show', [
                'business' => $businessModel->getKey(),
                'project' => $projectModel->getKey(),
            ])
            ->with('success', __('projects.held'));
    }

    public function resume(int $business, int $project): RedirectResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        $projectModel = $this->projectInBusiness((int) $businessModel->getKey(), $project);
        Gate::authorize('resume', [Project::class, $businessModel, $projectModel]);

        app(ResumeProjectAction::class)($businessModel, $projectModel, $this->user());

        return redirect()
            ->route('businesses.projects.show', [
                'business' => $businessModel->getKey(),
                'project' => $projectModel->getKey(),
            ])
            ->with('success', __('projects.resumed'));
    }

    /** @return list<array{id: int, name: string}> */
    private function customerOptions(int $businessId): array
    {
        return Customer::query()->where('business_id', $businessId)->orderBy('name')->get(['id', 'name'])->map(fn (Customer $c): array => [
            'id' => (int) $c->getKey(),
            'name' => $c->name,
        ])->all();
    }

    private function lineInProject(Project $project, int $lineId): ProjectBoqLine
    {
        $line = ProjectBoqLine::query()
            ->where('project_id', $project->getKey())
            ->find($lineId);

        if ($line === null) {
            abort(404);
        }

        return $line;
    }

    /**
     * Warning-only below-cost check (Batch C): the line price
     * per base unit against the on-hand-weighted average cost
     * of the product (no variant on a BOQ line). No stock or
     * no cost means no warning — never an invented cost. The
     * caller only asks when the viewer may see profit data.
     */
    private function belowCost(Business $business, ProjectBoqLine $line): bool
    {
        if ($line->product_id === null) {
            return false;
        }

        $balances = StockBalance::query()
            ->where('business_id', $business->getKey())
            ->where('product_id', (int) $line->product_id)
            ->where('variant_key', 0)
            ->get(['on_hand', 'average_cost']);

        $weighted = BigDecimal::zero();
        $onHand = BigDecimal::zero();
        foreach ($balances as $balance) {
            $qty = BigDecimal::of((string) $balance->on_hand);
            if ($qty->isPositive()) {
                $weighted = $weighted->plus($qty->multipliedBy(BigDecimal::of((string) $balance->average_cost)));
                $onHand = $onHand->plus($qty);
            }
        }

        if (! $onHand->isPositive()) {
            return false;
        }

        $averageCost = $weighted->dividedBy($onHand, 4, RoundingMode::HalfUp);
        if (! $averageCost->isPositive()) {
            return false;
        }

        $factor = BigDecimal::one();
        if ($line->unit_id !== null) {
            $conversion = ProductUnit::query()
                ->where('product_id', (int) $line->product_id)
                ->where('unit_id', (int) $line->unit_id)
                ->value('conversion_factor');
            if ($conversion !== null && BigDecimal::of((string) $conversion)->isPositive()) {
                $factor = BigDecimal::of((string) $conversion);
            }
        }

        $pricePerBase = BigDecimal::of((string) $line->unit_price)
            ->dividedBy($factor, 4, RoundingMode::HalfUp);

        return $pricePerBase->isLessThan($averageCost);
    }

    private function projectInBusiness(int $businessId, int $projectId): Project
    {
        $project = Project::query()
            ->where('business_id', $businessId)
            ->find($projectId);

        if ($project === null) {
            abort(404);
        }

        return $project;
    }

    /**
     * @return array{quotations: list<array{id: int, document_number: string, total_amount: string, status: string}>, orders: list<array{id: int, document_number: string, total_amount: string, status: string}>, invoices: list<array{id: int, document_number: string, total_amount: string, currency: string, status: string}>, returns: list<array{id: int, document_number: string, total_amount: string, status: string}>, expenses: list<array{id: int, expense_number: string, total_amount: string, status: string}>}
     */
    private function linkedDocuments(Business $businessModel, Project $projectModel): array
    {
        $businessId = (int) $businessModel->getKey();
        $projectId = (int) $projectModel->getKey();

        return [
            'quotations' => Quotation::query()->where('business_id', $businessId)->where('project_id', $projectId)
                ->orderByDesc('id')->get(['id', 'document_number', 'total_amount', 'status'])
                ->map(fn (Quotation $q): array => ['id' => (int) $q->getKey(), 'document_number' => $q->document_number, 'total_amount' => (string) $q->total_amount, 'status' => $q->status])->all(),
            'orders' => SalesOrder::query()->where('business_id', $businessId)->where('project_id', $projectId)
                ->orderByDesc('id')->get(['id', 'document_number', 'total_amount', 'status'])
                ->map(fn (SalesOrder $o): array => ['id' => (int) $o->getKey(), 'document_number' => $o->document_number, 'total_amount' => (string) $o->total_amount, 'status' => $o->status])->all(),
            'invoices' => SalesInvoice::query()->where('business_id', $businessId)->where('project_id', $projectId)
                ->orderByDesc('id')->get(['id', 'document_number', 'total_amount', 'currency', 'status'])
                ->map(fn (SalesInvoice $i): array => ['id' => (int) $i->getKey(), 'document_number' => $i->document_number, 'total_amount' => (string) $i->total_amount, 'currency' => $i->currency, 'status' => $i->status])->all(),
            'returns' => SalesReturn::query()->where('business_id', $businessId)->where('project_id', $projectId)
                ->orderByDesc('id')->get(['id', 'document_number', 'total_amount', 'status'])
                ->map(fn (SalesReturn $r): array => ['id' => (int) $r->getKey(), 'document_number' => $r->document_number, 'total_amount' => (string) $r->total_amount, 'status' => $r->status])->all(),
            'expenses' => Expense::query()->where('business_id', $businessId)->where('project_id', $projectId)
                ->orderByDesc('id')->get(['id', 'expense_number', 'total_amount', 'status'])
                ->map(fn (Expense $e): array => ['id' => (int) $e->getKey(), 'expense_number' => $e->expense_number, 'total_amount' => (string) $e->total_amount, 'status' => $e->status])->all(),
        ];
    }
}
