<?php

declare(strict_types=1);

namespace App\Modules\LandedCost\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\LandedCost\Actions\CreateLandedCostDocumentAction;
use App\Modules\LandedCost\Models\LandedCostDocument;
use App\Modules\LandedCost\Requests\StoreLandedCostDocumentRequest;
use App\Modules\LandedCost\Services\LandedCostPostingService;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Parties\Services\SupplierSearchService;
use App\Modules\Purchasing\Models\PurchaseReceipt;
use App\Shared\Attribution\AttributionPresenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Landed-cost documents (F14.5): list, create (draft), show,
 * post and cancel. All require `landed_cost.manage`
 * (owner/manager/accountant). Posting accrues the total to the
 * document's supplier and allocates it across the linked
 * receipt lines through the Landed Cost Clearing account;
 * cancelling reverses both journals and restores the averages
 * pro-rata.
 */
final class LandedCostDocumentController extends Controller
{
    use ResolvesBusiness;

    public function index(int $business, Request $request): Response
    {
        $businessModel = $this->accessibleBusiness($business);
        Gate::authorize('viewAny', [LandedCostDocument::class, $businessModel]);

        $documents = LandedCostDocument::query()
            ->where('business_id', $businessModel->getKey())
            ->when($request->query('supplier_id'), fn ($query, $supplierId) => $query->where('supplier_id', (int) $supplierId))
            ->when($request->query('status'), fn ($query, $status) => $query->where('status', $status))
            ->when($request->query('date_from'), fn ($query, $from) => $query->whereDate('created_at', '>=', $from))
            ->when($request->query('date_to'), fn ($query, $to) => $query->whereDate('created_at', '<=', $to))
            ->when($request->query('search'), fn ($query, $search) => $query->where(fn ($inner) => $inner
                ->where('document_number', 'like', '%'.$search.'%')
                ->orWhereHas('supplier', fn ($supplier) => $supplier->where('name', 'like', '%'.$search.'%'))))
            ->with('supplier')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (LandedCostDocument $document): array => [
                'id' => $document->getKey(),
                'document_number' => $document->document_number,
                'supplier_name' => $document->supplier->name,
                'allocation_method' => $document->allocation_method,
                'total_amount' => (string) $document->total_amount,
                'status' => $document->status,
                'posted_at' => $document->posted_at?->format('Y-m-d'),
                'created_at' => $document->created_at->toDateString(),
            ]);

        return Inertia::render('Business/LandedCost/Index', [
            'business' => [
                'id' => $businessModel->getKey(),
                'name' => $businessModel->name,
            ],
            'baseCurrency' => $businessModel->base_currency,
            'documents' => $documents,
            'filters' => [
                'supplier_id' => $request->query('supplier_id'),
                'status' => $request->query('status'),
                'date_from' => $request->query('date_from'),
                'date_to' => $request->query('date_to'),
                'search' => $request->query('search'),
            ],
            // Only the supplier the filter is on: the picker searches
            // the rest on the server.
            'suppliers' => app(SupplierSearchService::class)->find($businessModel, $request->query('supplier_id')),
        ]);
    }

    /**
     * The list filter's live supplier search: a GET that writes nothing.
     */
    public function supplierLookup(int $business, Request $request): JsonResponse
    {
        $businessModel = $this->accessibleBusiness($business);

        Gate::authorize('viewAny', [LandedCostDocument::class, $businessModel]);

        return response()->json([
            'suppliers' => app(SupplierSearchService::class)->search($businessModel, (string) $request->query('q', '')),
        ]);
    }

    public function create(int $business): Response
    {
        $businessModel = $this->accessibleBusiness($business);
        Gate::authorize('create', [LandedCostDocument::class, $businessModel]);

        $suppliers = Supplier::query()
            ->where('business_id', $businessModel->getKey())
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (Supplier $supplier): array => [
                'id' => $supplier->getKey(),
                'name' => $supplier->name,
            ])
            ->all();

        // Each receipt carries its goods supplier (the linked
        // invoice's, else the order's) so the form can filter
        // by the chosen supplier, plus the line weight/volume
        // and invoice rate the allocation preview needs to
        // mirror LandedCostAllocator's bases.
        $receipts = PurchaseReceipt::query()
            ->where('business_id', $businessModel->getKey())
            ->where('status', PurchaseReceipt::STATUS_POSTED)
            ->with([
                'lines.product:id,name_ar,sku,weight_kg,volume_m3',
                'invoice:id,document_number,currency,supplier_id,exchange_rate',
                'invoice.supplier:id,name',
                'order:id,supplier_id',
                'order.supplier:id,name',
            ])
            ->orderByDesc('id')
            ->get()
            ->map(fn (PurchaseReceipt $receipt): array => [
                'id' => $receipt->getKey(),
                'document_number' => $receipt->document_number,
                'invoice_number' => $receipt->invoice?->document_number,
                'supplier_id' => $receipt->invoice !== null
                    ? (int) $receipt->invoice->supplier_id
                    : ($receipt->order !== null ? (int) $receipt->order->supplier_id : null),
                'supplier_name' => $receipt->invoice !== null
                    ? $receipt->invoice->supplier->name
                    : $receipt->order?->supplier->name,
                'currency' => $receipt->invoice !== null ? $receipt->invoice->currency : $businessModel->base_currency,
                'exchange_rate' => $receipt->invoice !== null ? (string) $receipt->invoice->exchange_rate : '1',
                'received_at' => $receipt->received_at->format('Y-m-d'),
                'lines' => $receipt->lines->map(fn ($line): array => [
                    'id' => $line->getKey(),
                    'product_name' => $line->product->name_ar,
                    'sku' => $line->product->sku,
                    'base_quantity' => (string) $line->base_quantity,
                    'unit_cost' => (string) $line->unit_cost,
                    'weight_kg' => (string) $line->product->weight_kg,
                    'volume_m3' => (string) $line->product->volume_m3,
                ])->all(),
            ])
            ->all();

        return Inertia::render('Business/LandedCost/Create', [
            'business' => [
                'id' => $businessModel->getKey(),
                'name' => $businessModel->name,
            ],
            'baseCurrency' => $businessModel->base_currency,
            'suppliers' => $suppliers,
            'receipts' => $receipts,
            'methods' => LandedCostDocument::METHODS,
            'componentTypes' => LandedCostDocument::COMPONENT_TYPES,
        ]);
    }

    public function store(int $business, StoreLandedCostDocumentRequest $request): RedirectResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        Gate::authorize('create', [LandedCostDocument::class, $businessModel]);

        $document = app(CreateLandedCostDocumentAction::class)(
            $businessModel,
            $request->validated(),
            $this->user(),
        );

        return redirect()
            ->route('businesses.landed-cost.show', ['business' => $businessModel->getKey(), 'document' => $document->getKey()])
            ->with('success', trans('landed_cost.created_message'));
    }

    public function show(int $business, LandedCostDocument $document): Response
    {
        $businessModel = $this->accessibleBusiness($business);
        Gate::authorize('view', [LandedCostDocument::class, $businessModel, $document]);

        if ((int) $document->business_id !== (int) $businessModel->getKey()) {
            abort(404);
        }

        $document->load(['supplier', 'components', 'allocations.product', 'allocations.receipt']);

        $journals = JournalEntry::query()
            ->where('business_id', $businessModel->getKey())
            ->whereIn('source_type', ['landed_cost_accrual', 'landed_cost_allocation', 'landed_cost_accrual_reversal', 'landed_cost_allocation_reversal'])
            ->where('source_id', $document->getKey())
            ->orderBy('id')
            ->get(['id', 'source_type', 'document_number'])
            ->map(fn (JournalEntry $journal): array => [
                'id' => $journal->getKey(),
                'source_type' => $journal->source_type,
                'document_number' => $journal->document_number,
            ])
            ->all();

        return Inertia::render('Business/LandedCost/Show', [
            'business' => [
                'id' => $businessModel->getKey(),
                'name' => $businessModel->name,
            ],
            'attribution' => AttributionPresenter::for($document, $businessModel),
            'baseCurrency' => $businessModel->base_currency,
            'document' => [
                'id' => $document->getKey(),
                'document_number' => $document->document_number,
                'supplier_name' => $document->supplier->name,
                'allocation_method' => $document->allocation_method,
                'total_amount' => (string) $document->total_amount,
                'status' => $document->status,
                'posted_at' => $document->posted_at?->format('Y-m-d'),
                'created_at' => $document->created_at->toDateString(),
                'notes' => $document->notes,
                'components' => $document->components->map(fn ($component): array => [
                    'component_type' => $component->component_type,
                    'amount' => (string) $component->amount,
                    'description' => $component->description,
                ])->all(),
                'allocations' => $document->allocations->map(fn ($allocation): array => [
                    'receipt_number' => $allocation->receipt->document_number,
                    'product_name' => $allocation->product->name_ar,
                    'received_quantity' => (string) $allocation->received_quantity,
                    'remaining_quantity' => (string) $allocation->remaining_quantity,
                    'sold_quantity' => (string) $allocation->sold_quantity,
                    'basis_value' => (string) $allocation->basis_value,
                    'allocated_amount' => (string) $allocation->allocated_amount,
                    'inventory_amount' => (string) $allocation->inventory_amount,
                    'cogs_amount' => (string) $allocation->cogs_amount,
                ])->all(),
            ],
            'journals' => $journals,
        ]);
    }

    public function post(int $business, LandedCostDocument $document): RedirectResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        Gate::authorize('post', [LandedCostDocument::class, $businessModel, $document]);

        if ((int) $document->business_id !== (int) $businessModel->getKey()) {
            abort(404);
        }

        app(LandedCostPostingService::class)->post($businessModel, $document, $this->user());

        return redirect()
            ->route('businesses.landed-cost.show', ['business' => $businessModel->getKey(), 'document' => $document->getKey()])
            ->with('success', trans('landed_cost.posted_message'));
    }

    public function cancel(int $business, LandedCostDocument $document): RedirectResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        Gate::authorize('cancel', [LandedCostDocument::class, $businessModel, $document]);

        if ((int) $document->business_id !== (int) $businessModel->getKey()) {
            abort(404);
        }

        app(LandedCostPostingService::class)->cancel($businessModel, $document, $this->user());

        return redirect()
            ->route('businesses.landed-cost.show', ['business' => $businessModel->getKey(), 'document' => $document->getKey()])
            ->with('success', trans('landed_cost.cancelled_message'));
    }
}
