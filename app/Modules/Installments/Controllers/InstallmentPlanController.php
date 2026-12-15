<?php

declare(strict_types=1);

namespace App\Modules\Installments\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Installments\Actions\AssessLateFeeAction;
use App\Modules\Installments\Actions\CancelInstallmentPlanAction;
use App\Modules\Installments\Actions\CollectInstallmentRowAction;
use App\Modules\Installments\Actions\CreateInstallmentPlanAction;
use App\Modules\Installments\Actions\RestructureInstallmentPlanAction;
use App\Modules\Installments\Actions\SettleInstallmentPlanAction;
use App\Modules\Installments\Actions\WaiveLateFeeAction;
use App\Modules\Installments\Models\InstallmentPlan;
use App\Modules\Installments\Models\InstallmentRow;
use App\Modules\Installments\Requests\CollectInstallmentRowRequest;
use App\Modules\Installments\Requests\RestructureInstallmentPlanRequest;
use App\Modules\Installments\Requests\SettleInstallmentPlanRequest;
use App\Modules\Installments\Requests\StoreInstallmentPlanRequest;
use App\Modules\Installments\Services\InstallmentPlanRefresher;
use App\Modules\Installments\Services\InstallmentStatusService;
use App\Modules\Payments\Models\PaymentMethod;
use App\Modules\Payments\Support\AllocatableDocumentRegistry;
use App\Modules\Sales\Models\SalesInvoice;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Installment plans (F15.1): list, create, show, assess/waive
 * late fees, early settle, restructure, cancel, and the
 * contract print. All require `installments.manage`
 * (owner/manager/accountant). The show page refreshes the
 * stored statuses first (the refresher) — payments allocate
 * through the generic payment flow, which knows nothing
 * about installments.
 */
final class InstallmentPlanController extends Controller
{
    use ResolvesBusiness;

    public function index(Request $request, int $business): Response
    {
        $businessModel = $this->accessibleBusiness($business);
        Gate::authorize('viewAny', [InstallmentPlan::class, $businessModel]);

        $query = trim((string) $request->input('q', ''));
        $status = (string) $request->input('status', '');
        $overdueOnly = $request->boolean('overdue');

        $plansQuery = InstallmentPlan::query()
            ->where('business_id', $businessModel->getKey())
            ->with(['customer:id,name', 'salesInvoice:id,document_number,currency,total_amount', 'rows'])
            ->orderByDesc('id');

        if ($query !== '') {
            $plansQuery->where(function ($inner) use ($query): void {
                $inner->whereHas('customer', fn ($customer) => $customer->where('name', 'like', '%'.$query.'%'))
                    ->orWhereHas('salesInvoice', fn ($invoice) => $invoice->where('document_number', 'like', '%'.$query.'%'));
            });
        }

        if (in_array($status, [InstallmentPlan::STATUS_ACTIVE, InstallmentPlan::STATUS_COMPLETED, InstallmentPlan::STATUS_CANCELLED], true)) {
            $plansQuery->where('status', $status);
        }

        if ($overdueOnly) {
            $plansQuery->where('status', InstallmentPlan::STATUS_ACTIVE)
                ->whereHas('rows', fn ($rows) => $rows
                    ->whereIn('status', [
                        InstallmentRow::STATUS_PENDING,
                        InstallmentRow::STATUS_DUE,
                        InstallmentRow::STATUS_OVERDUE,
                        InstallmentRow::STATUS_PARTIAL,
                    ])
                    ->whereDate('due_date', '<', CarbonImmutable::today()->toDateString()));
        }

        $statuses = app(InstallmentStatusService::class);

        $plans = $plansQuery->paginate(15)->withQueryString()
            ->through(function (InstallmentPlan $plan) use ($statuses): array {
                $remaining = $statuses->planRemaining($plan);
                $next = null;

                foreach ($plan->rows as $row) {
                    if (! $row->isOpen()) {
                        continue;
                    }

                    $outstanding = $statuses->outstandingFor($row);

                    if ($outstanding->isPositive()) {
                        $next = [
                            'number' => $row->number,
                            'due_date' => $row->due_date->toDateString(),
                            'amount' => (string) $outstanding->toScale(4, RoundingMode::HalfUp),
                        ];
                        break;
                    }
                }

                return [
                    'id' => $plan->getKey(),
                    'customer_name' => $plan->customer->name,
                    'document_number' => $plan->salesInvoice->document_number,
                    'currency' => $plan->salesInvoice->currency,
                    'total_amount' => (string) $plan->total_amount,
                    'down_payment_amount' => (string) $plan->down_payment_amount,
                    'remaining_amount' => (string) $remaining->toScale(4, RoundingMode::HalfUp),
                    'next_installment' => $next,
                    'installment_count' => $plan->installment_count,
                    'status' => $plan->status,
                    'created_at' => $plan->created_at->toDateString(),
                ];
            });

        return Inertia::render('Business/Installments/Index', [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'plans' => $plans,
            'filters' => [
                'q' => $query,
                'status' => $status,
                'overdue' => $overdueOnly,
            ],
            'canCreate' => Gate::allows('create', [InstallmentPlan::class, $businessModel]),
        ]);
    }

    /**
     * Live invoice search for the create form: POSTED invoices
     * with a positive outstanding, matched by document number
     * or customer name (never the full list).
     */
    public function invoiceSearch(Request $request, int $business): JsonResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        Gate::authorize('create', [InstallmentPlan::class, $businessModel]);

        $query = trim((string) $request->input('q', ''));

        $invoices = SalesInvoice::query()
            ->where('business_id', $businessModel->getKey())
            ->where('status', SalesInvoice::STATUS_POSTED)
            ->with('customer:id,name')
            ->when($query !== '', function ($inner) use ($query): void {
                $inner->where(function ($match) use ($query): void {
                    $match->where('document_number', 'like', '%'.$query.'%')
                        ->orWhereHas('customer', fn ($customer) => $customer->where('name', 'like', '%'.$query.'%'));
                });
            })
            ->orderByDesc('id')
            ->limit(50)
            ->get()
            ->map(function (SalesInvoice $invoice) use ($businessModel): array {
                $resolved = AllocatableDocumentRegistry::resolve(
                    $businessModel, 'sales_invoice', (int) $invoice->getKey(),
                );

                return [
                    'id' => (int) $invoice->getKey(),
                    'document_number' => $invoice->document_number,
                    'customer_name' => $invoice->customer->name,
                    'currency' => $invoice->currency,
                    'total_amount' => (string) $invoice->total_amount,
                    'outstanding_amount' => $resolved !== null ? $resolved['outstanding'] : '0.0000',
                ];
            })
            ->filter(fn (array $invoice): bool => (float) $invoice['outstanding_amount'] > 0)
            ->take(20)
            ->values();

        return response()->json(['invoices' => $invoices]);
    }

    public function create(int $business): Response
    {
        $businessModel = $this->accessibleBusiness($business);
        Gate::authorize('create', [InstallmentPlan::class, $businessModel]);

        return Inertia::render('Business/Installments/Create', array_merge(
            ['business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name]],
            $this->formOptions($businessModel),
        ));
    }

    public function store(StoreInstallmentPlanRequest $request, int $business): RedirectResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        Gate::authorize('create', [InstallmentPlan::class, $businessModel]);

        $plan = app(CreateInstallmentPlanAction::class)(
            $businessModel, $request->validated(), $request->user(),
        );

        return redirect()
            ->route('businesses.installments.show', [
                'business' => $businessModel->getKey(),
                'installment' => $plan->getKey(),
            ])
            ->with('success', __('installments.created'));
    }

    public function show(int $business, int $installment): Response
    {
        $businessModel = $this->accessibleBusiness($business);
        $plan = $this->planInBusiness((int) $businessModel->getKey(), $installment);
        Gate::authorize('view', [InstallmentPlan::class, $businessModel, $plan]);

        $plan = app(InstallmentPlanRefresher::class)->refresh($plan);
        $plan->load(['customer:id,name,phone', 'salesInvoice:id,document_number,currency,exchange_rate,total_amount,posted_at', 'rows']);

        $statuses = app(InstallmentStatusService::class);
        $rows = $plan->rows->map(function (InstallmentRow $row) use ($statuses): array {
            $paid = $statuses->paidFor($row);

            return [
                'id' => $row->getKey(),
                'number' => $row->number,
                'due_date' => $row->due_date->toDateString(),
                'amount' => (string) $row->amount,
                'fee_amount' => (string) $row->fee_amount,
                'waived_fee_amount' => (string) $row->waived_fee_amount,
                'paid_amount' => (string) $paid->toScale(4, RoundingMode::HalfUp),
                'outstanding_amount' => (string) $statuses->outstandingFor($row, $paid)->toScale(4, RoundingMode::HalfUp),
                'status' => $row->status,
                'paid_at' => $row->paid_at?->toDateString(),
            ];
        })->all();

        return Inertia::render('Business/Installments/Show', [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'plan' => [
                'id' => $plan->getKey(),
                'customer_name' => $plan->customer->name,
                'customer_phone' => $plan->customer->phone,
                'document_number' => $plan->salesInvoice->document_number,
                'currency' => $plan->salesInvoice->currency,
                'exchange_rate' => (string) $plan->salesInvoice->exchange_rate,
                'invoice_total' => (string) $plan->salesInvoice->total_amount,
                'down_payment_amount' => (string) $plan->down_payment_amount,
                'total_amount' => (string) $plan->total_amount,
                'remaining_amount' => (string) $statuses->planRemaining($plan)->toScale(4, RoundingMode::HalfUp),
                'installment_count' => $plan->installment_count,
                'interval' => $plan->interval,
                'start_date' => $plan->start_date->toDateString(),
                'late_fee_percent' => (string) $plan->late_fee_percent,
                'late_fee_grace_days' => $plan->late_fee_grace_days,
                'status' => $plan->status,
                'restructure_count' => $plan->restructure_count,
                'guarantor_name' => $plan->guarantor_name,
                'guarantor_phone' => $plan->guarantor_phone,
                'guarantor_national_id' => $plan->guarantor_national_id,
                'notes' => $plan->notes,
            ],
            'rows' => $rows,
            'paymentMethods' => PaymentMethod::query()->where('business_id', (int) $businessModel->getKey())->orderBy('id')->get()->map(fn (PaymentMethod $method): array => [
                'id' => (int) $method->getKey(),
                'name' => $method->name_ar,
                'code' => $method->code,
            ])->all(),
            'cashAccounts' => $businessModel->cashAccounts()->orderBy('id')->get(['id', 'name_ar', 'currency'])->all(),
        ]);
    }

    public function collect(CollectInstallmentRowRequest $request, int $business, int $installment, int $row): RedirectResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        $plan = $this->planInBusiness((int) $businessModel->getKey(), $installment);
        Gate::authorize('collect', [InstallmentPlan::class, $businessModel, $plan]);

        $rowModel = $this->rowInPlan($plan, $row);
        app(CollectInstallmentRowAction::class)(
            $businessModel, $plan, $rowModel, $request->validated(), $request->user(),
        );

        return redirect()
            ->route('businesses.installments.show', [
                'business' => $businessModel->getKey(),
                'installment' => $plan->getKey(),
            ])
            ->with('success', __('installments.collected'));
    }

    public function assess(int $business, int $installment, int $row): RedirectResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        $plan = $this->planInBusiness((int) $businessModel->getKey(), $installment);
        Gate::authorize('assess', [InstallmentPlan::class, $businessModel, $plan]);

        $rowModel = $this->rowInPlan($plan, $row);
        app(AssessLateFeeAction::class)($businessModel, $rowModel, [], $this->user());

        return redirect()
            ->route('businesses.installments.show', [
                'business' => $businessModel->getKey(),
                'installment' => $plan->getKey(),
            ])
            ->with('success', __('installments.late_fee_assessed'));
    }

    public function waive(int $business, int $installment, int $row): RedirectResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        $plan = $this->planInBusiness((int) $businessModel->getKey(), $installment);
        Gate::authorize('waive', [InstallmentPlan::class, $businessModel, $plan]);

        $rowModel = $this->rowInPlan($plan, $row);
        app(WaiveLateFeeAction::class)($businessModel, $rowModel, $this->user());

        return redirect()
            ->route('businesses.installments.show', [
                'business' => $businessModel->getKey(),
                'installment' => $plan->getKey(),
            ])
            ->with('success', __('installments.late_fee_waived'));
    }

    public function settle(SettleInstallmentPlanRequest $request, int $business, int $installment): RedirectResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        $plan = $this->planInBusiness((int) $businessModel->getKey(), $installment);
        Gate::authorize('settle', [InstallmentPlan::class, $businessModel, $plan]);

        app(SettleInstallmentPlanAction::class)(
            $businessModel, $plan, $request->validated(), $request->user(),
        );

        return redirect()
            ->route('businesses.installments.show', [
                'business' => $businessModel->getKey(),
                'installment' => $plan->getKey(),
            ])
            ->with('success', __('installments.settled'));
    }

    public function restructure(RestructureInstallmentPlanRequest $request, int $business, int $installment): RedirectResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        $plan = $this->planInBusiness((int) $businessModel->getKey(), $installment);
        Gate::authorize('restructure', [InstallmentPlan::class, $businessModel, $plan]);

        app(RestructureInstallmentPlanAction::class)(
            $businessModel, $plan, $request->validated(), $request->user(),
        );

        return redirect()
            ->route('businesses.installments.show', [
                'business' => $businessModel->getKey(),
                'installment' => $plan->getKey(),
            ])
            ->with('success', __('installments.restructured'));
    }

    public function cancel(int $business, int $installment): RedirectResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        $plan = $this->planInBusiness((int) $businessModel->getKey(), $installment);
        Gate::authorize('cancel', [InstallmentPlan::class, $businessModel, $plan]);

        app(CancelInstallmentPlanAction::class)($businessModel, $plan, $this->user());

        return redirect()
            ->route('businesses.installments.show', [
                'business' => $businessModel->getKey(),
                'installment' => $plan->getKey(),
            ])
            ->with('success', __('installments.cancelled'));
    }

    public function contract(int $business, int $installment): Response
    {
        $businessModel = $this->accessibleBusiness($business);
        $plan = $this->planInBusiness((int) $businessModel->getKey(), $installment);
        Gate::authorize('view', [InstallmentPlan::class, $businessModel, $plan]);

        $plan = app(InstallmentPlanRefresher::class)->refresh($plan);
        $plan->load(['customer:id,name,phone', 'salesInvoice:id,document_number,currency,total_amount,posted_at', 'rows']);

        $statuses = app(InstallmentStatusService::class);

        return Inertia::render('Business/Installments/Contract', [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'plan' => [
                'id' => $plan->getKey(),
                'customer_name' => $plan->customer->name,
                'customer_phone' => $plan->customer->phone,
                'document_number' => $plan->salesInvoice->document_number,
                'currency' => $plan->salesInvoice->currency,
                'invoice_total' => (string) $plan->salesInvoice->total_amount,
                'posted_at' => $plan->salesInvoice->posted_at?->toDateString(),
                'down_payment_amount' => (string) $plan->down_payment_amount,
                'total_amount' => (string) $plan->total_amount,
                'installment_count' => $plan->installment_count,
                'interval' => $plan->interval,
                'start_date' => $plan->start_date->toDateString(),
                'late_fee_percent' => (string) $plan->late_fee_percent,
                'late_fee_grace_days' => $plan->late_fee_grace_days,
                'status' => $plan->status,
                'guarantor_name' => $plan->guarantor_name,
                'guarantor_phone' => $plan->guarantor_phone,
                'guarantor_national_id' => $plan->guarantor_national_id,
                'notes' => $plan->notes,
            ],
            'rows' => $plan->rows->map(fn (InstallmentRow $row): array => [
                'number' => $row->number,
                'due_date' => $row->due_date->toDateString(),
                'amount' => (string) $row->amount,
                'status' => $row->status,
            ])->all(),
            'remainingAmount' => (string) $statuses->planRemaining($plan)->toScale(4, RoundingMode::HalfUp),
        ]);
    }

    /** @return array{invoices: list<array{id: int, document_number: string, customer_name: string, currency: string, total_amount: string, outstanding_amount: string}>, paymentMethods: list<array{id: int, name: string, code: string}>, cashAccounts: list<array{id: int, name_ar: string, currency: string}>, lateFeePercent: string, lateFeeGraceDays: int} */
    private function formOptions(Business $businessModel): array
    {
        $businessId = (int) $businessModel->getKey();

        $invoices = SalesInvoice::query()
            ->where('business_id', $businessId)
            ->where('status', SalesInvoice::STATUS_POSTED)
            ->with('customer:id,name')
            ->orderByDesc('id')
            ->limit(50)
            ->get()
            ->map(function (SalesInvoice $invoice) use ($businessModel): array {
                $resolved = AllocatableDocumentRegistry::resolve(
                    $businessModel, 'sales_invoice', (int) $invoice->getKey(),
                );

                return [
                    'id' => (int) $invoice->getKey(),
                    'document_number' => $invoice->document_number,
                    'customer_name' => $invoice->customer->name,
                    'currency' => $invoice->currency,
                    'total_amount' => (string) $invoice->total_amount,
                    'outstanding_amount' => $resolved !== null ? $resolved['outstanding'] : '0.0000',
                ];
            })
            ->filter(fn (array $invoice): bool => (float) $invoice['outstanding_amount'] > 0)
            ->take(20)
            ->values()
            ->all();

        return [
            'invoices' => $invoices,
            'paymentMethods' => PaymentMethod::query()->where('business_id', (int) $businessModel->getKey())->orderBy('id')->get()->map(fn (PaymentMethod $method): array => [
                'id' => (int) $method->getKey(),
                'name' => $method->name_ar,
                'code' => $method->code,
            ])->all(),
            'cashAccounts' => $businessModel->cashAccounts()->orderBy('id')->get()->map(fn (CashAccount $account): array => [
                'id' => (int) $account->getKey(),
                'name_ar' => $account->name_ar,
                'currency' => $account->currency,
            ])->all(),
            'lateFeePercent' => (string) ($businessModel->settings->late_fee_percent ?? '0.00'),
            'lateFeeGraceDays' => (int) ($businessModel->settings->late_fee_grace_days ?? 0),
        ];
    }

    private function planInBusiness(int $businessId, int $planId): InstallmentPlan
    {
        $plan = InstallmentPlan::query()
            ->where('business_id', $businessId)
            ->find($planId);

        if ($plan === null) {
            abort(404);
        }

        return $plan;
    }

    private function rowInPlan(InstallmentPlan $plan, int $rowId): InstallmentRow
    {
        $row = InstallmentRow::query()
            ->where('installment_plan_id', $plan->getKey())
            ->find($rowId);

        if ($row === null) {
            abort(404);
        }

        return $row;
    }
}
