<?php

declare(strict_types=1);

namespace App\Modules\Projects\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\Expense;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\Unit;
use App\Modules\Parties\Models\Customer;
use App\Modules\Projects\Actions\AddBoqLineAction;
use App\Modules\Projects\Actions\CancelProjectAction;
use App\Modules\Projects\Actions\CloseProjectAction;
use App\Modules\Projects\Actions\CreateProjectAction;
use App\Modules\Projects\Actions\CreateQuotationFromBoqAction;
use App\Modules\Projects\Models\Project;
use App\Modules\Projects\Requests\StoreBoqLineRequest;
use App\Modules\Projects\Requests\StoreProjectRequest;
use App\Modules\Projects\Services\ProjectFulfillmentService;
use App\Modules\Projects\Services\ProjectStatementService;
use App\Modules\Sales\Models\Quotation;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Models\SalesReturn;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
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

    public function index(int $business): Response
    {
        $businessModel = $this->accessibleBusiness($business);
        Gate::authorize('viewAny', [Project::class, $businessModel]);

        $projects = Project::query()
            ->where('business_id', $businessModel->getKey())
            ->with(['customer:id,name'])
            ->orderByDesc('id')
            ->get()
            ->map(fn (Project $project): array => [
                'id' => $project->getKey(),
                'code' => $project->code,
                'name' => $project->name,
                'customer_name' => $project->customer->name,
                'site_address' => $project->site_address,
                'start_date' => $project->start_date?->toDateString(),
                'expected_end_date' => $project->expected_end_date?->toDateString(),
                'status' => $project->status,
            ])
            ->all();

        return Inertia::render('Business/Projects/Index', [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'projects' => $projects,
        ]);
    }

    public function create(int $business): Response
    {
        $businessModel = $this->accessibleBusiness($business);
        Gate::authorize('create', [Project::class, $businessModel]);

        return Inertia::render('Business/Projects/Create', [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'customers' => Customer::query()->where('business_id', $businessModel->getKey())->orderBy('name')->get(['id', 'name'])->map(fn (Customer $c): array => [
                'id' => (int) $c->getKey(),
                'name' => $c->name,
            ])->all(),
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

        $progress = array_map(fn (array $row): array => [
            'id' => $row['line']->getKey(),
            'description' => $row['line']->description,
            'product_name' => $row['line']->product?->name_ar,
            'unit_name' => $row['line']->unit?->name_ar,
            'ordered' => $row['ordered'],
            'delivered' => $row['delivered'],
            'remaining' => $row['remaining'],
            'status' => $row['status'],
            'unit_price' => (string) $row['line']->unit_price,
        ], $fulfillment->lineProgress($projectModel));

        return Inertia::render('Business/Projects/Show', [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'project' => [
                'id' => $projectModel->getKey(),
                'code' => $projectModel->code,
                'name' => $projectModel->name,
                'customer_name' => $projectModel->customer->name,
                'customer_phone' => $projectModel->customer->phone,
                'site_address' => $projectModel->site_address,
                'start_date' => $projectModel->start_date?->toDateString(),
                'expected_end_date' => $projectModel->expected_end_date?->toDateString(),
                'status' => $projectModel->status,
                'notes' => $projectModel->notes,
            ],
            'boq' => $progress,
            'fulfillment' => $fulfillment->totals($projectModel),
            'statement' => $statement,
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
