<?php

declare(strict_types=1);

namespace App\Modules\Sales\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Catalog\Models\Product;
use App\Modules\Parties\Models\Customer;
use App\Modules\Sales\Actions\CreateWarrantyAction;
use App\Modules\Sales\Actions\UpdateWarrantyAction;
use App\Modules\Sales\Actions\VoidWarrantyAction;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesInvoiceLine;
use App\Modules\Sales\Models\Warranty;
use App\Modules\Sales\Models\WarrantyClaim;
use App\Modules\Sales\Requests\StoreWarrantyRequest;
use App\Modules\Sales\Requests\UpdateWarrantyRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Warranties (F8.15): the list (serial / customer / invoice search,
 * status and expired filters), the create form (pick a posted
 * invoice, then one of its lines), the card (with its claims), the
 * correction of the correctable fields, the void, and the printable
 * A4 card. Registration posts no journal and moves no stock.
 */
final class WarrantiesController extends Controller
{
    use ResolvesBusiness;

    public function index(int $business, Request $request): Response
    {
        $businessModel = self::accessibleBusiness($business);

        Gate::authorize('viewAny', [Warranty::class, $businessModel]);

        $businessId = (int) $businessModel->getKey();

        $warranties = Warranty::query()
            ->where('business_id', $businessId)
            ->when($request->query('status'), fn ($query, $status) => $query->where('status', $status))
            ->when($request->query('expired') === '1', fn ($query) => $query->whereDate('coverage_end_date', '<', today()))
            ->when($request->query('expired') === '0', fn ($query) => $query->whereDate('coverage_end_date', '>=', today()))
            ->when($request->query('customer_id'), fn ($query, $customerId) => $query->where('customer_id', (int) $customerId))
            ->when($request->query('product_id'), fn ($query, $productId) => $query->where('product_id', (int) $productId))
            ->when($request->query('expiry_from'), fn ($query, $from) => $query->whereDate('coverage_end_date', '>=', $from))
            ->when($request->query('expiry_to'), fn ($query, $to) => $query->whereDate('coverage_end_date', '<=', $to))
            ->when($request->query('q'), function ($query, $q) {
                $query->where(function ($inner) use ($q) {
                    $inner->where('warranty_number', 'like', '%'.$q.'%')
                        ->orWhere('serial_number', 'like', '%'.$q.'%')
                        ->orWhereHas('customer', fn ($customer) => $customer->where('name', 'like', '%'.$q.'%'))
                        ->orWhereHas('salesInvoice', fn ($invoice) => $invoice->where('document_number', 'like', '%'.$q.'%'));
                });
            })
            ->with(['customer:id,name,code', 'product:id,name_ar,sku', 'salesInvoice:id,document_number'])
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (Warranty $warranty) => [
                'id' => $warranty->getKey(),
                'warranty_number' => $warranty->warranty_number,
                'status' => $warranty->status,
                'is_expired' => $warranty->isExpired(),
                'serial_number' => $warranty->serial_number,
                'lot_number' => $warranty->lot_number,
                'coverage_start_date' => $warranty->coverage_start_date->toDateString(),
                'coverage_end_date' => $warranty->coverage_end_date->toDateString(),
                'customer' => $warranty->customer !== null ? [
                    'id' => $warranty->customer->getKey(),
                    'name' => $warranty->customer->name,
                    'code' => $warranty->customer->code,
                ] : null,
                'product' => $warranty->product !== null ? [
                    'id' => $warranty->product->getKey(),
                    'name_ar' => $warranty->product->name_ar,
                    'sku' => $warranty->product->sku,
                ] : null,
                'invoice' => $warranty->salesInvoice !== null ? [
                    'id' => $warranty->salesInvoice->getKey(),
                    'document_number' => $warranty->salesInvoice->document_number,
                ] : null,
                'created_at' => $warranty->created_at?->toDateTimeString(),
            ]);

        return Inertia::render('Business/Sales/Warranties', [
            'business' => ['id' => $businessId, 'name' => $businessModel->name],
            'warranties' => $warranties,
            'filters' => $request->only(['status', 'expired', 'q', 'customer_id', 'product_id', 'expiry_from', 'expiry_to']),
            'customers' => Customer::query()->where('business_id', $businessId)->orderBy('name')->get(['id', 'name', 'code', 'phone'])->all(),
            'products' => Product::query()->where('business_id', $businessId)->orderBy('name_ar')->get(['id', 'name_ar', 'sku'])->all(),
            'statuses' => Warranty::STATUSES,
            'canManage' => Gate::allows('create', [Warranty::class, $businessModel]),
        ]);
    }

    public function create(int $business): Response
    {
        $businessModel = self::accessibleBusiness($business);

        Gate::authorize('create', [Warranty::class, $businessModel]);

        $businessId = (int) $businessModel->getKey();

        $invoices = SalesInvoice::query()
            ->where('business_id', $businessId)
            ->where('status', SalesInvoice::STATUS_POSTED)
            ->with('customer:id,name')
            ->orderByDesc('posted_at')
            ->limit(100)
            ->get(['id', 'document_number', 'customer_id', 'posted_at'])
            ->map(fn (SalesInvoice $invoice) => [
                'id' => $invoice->getKey(),
                'document_number' => $invoice->document_number,
                'customer_name' => $invoice->customer?->name,
                'posted_at' => $invoice->posted_at?->toDateString(),
            ]);

        return Inertia::render('Business/Sales/WarrantyForm', [
            'business' => ['id' => $businessId, 'name' => $businessModel->name],
            'warranty' => null,
            'invoices' => $invoices,
        ]);
    }

    /** The posted invoice's lines for the create form (JSON, no CSRF needed). */
    public function invoiceLines(int $business, int $invoice): JsonResponse
    {
        $businessModel = self::accessibleBusiness($business);

        Gate::authorize('viewAny', [Warranty::class, $businessModel]);

        $invoiceModel = SalesInvoice::query()
            ->where('business_id', (int) $businessModel->getKey())
            ->where('status', SalesInvoice::STATUS_POSTED)
            ->findOrFail($invoice);

        $lines = SalesInvoiceLine::query()
            ->where('sales_invoice_id', (int) $invoiceModel->getKey())
            ->with(['product:id,name_ar,sku', 'variant:id,name', 'unit:id,name_ar'])
            ->get()
            ->map(fn (SalesInvoiceLine $line) => [
                'id' => $line->getKey(),
                'product' => $line->product !== null ? [
                    'id' => $line->product->getKey(),
                    'name_ar' => $line->product->name_ar,
                    'sku' => $line->product->sku,
                ] : null,
                'variant' => $line->variant !== null ? [
                    'id' => $line->variant->getKey(),
                    'name' => $line->variant->name,
                ] : null,
                'unit' => $line->unit !== null ? [
                    'id' => $line->unit->getKey(),
                    'name_ar' => $line->unit->name_ar,
                ] : null,
                'unit_quantity' => $line->unit_quantity,
                'warranties_count' => Warranty::query()
                    ->where('sales_invoice_line_id', (int) $line->getKey())
                    ->count(),
            ]);

        return response()->json(['lines' => $lines]);
    }

    public function store(StoreWarrantyRequest $request, int $business): RedirectResponse|JsonResponse
    {
        $businessModel = self::accessibleBusiness($business);

        Gate::authorize('create', [Warranty::class, $businessModel]);

        $warranty = app(CreateWarrantyAction::class)(
            $businessModel, $request->validated(), $request->user(),
        );

        if ($request->wantsJson()) {
            return response()->json(['warranty' => $warranty->fresh()], 201);
        }

        return redirect()
            ->route('businesses.sales.warranties.show', [
                'business' => $businessModel->getKey(),
                'warranty' => $warranty->getKey(),
            ])
            ->with('success', __('warranty.created'));
    }

    public function show(int $business, int $warranty): Response
    {
        $businessModel = self::accessibleBusiness($business);

        $warrantyModel = $this->warrantyInBusiness((int) $businessModel->getKey(), $warranty);

        Gate::authorize('view', [Warranty::class, $businessModel, $warrantyModel]);

        $warrantyModel->load([
            'customer:id,name,code,phone',
            'salesInvoice:id,document_number,status,total_amount,posted_at',
            'salesInvoiceLine:id,unit_quantity,line_total',
            'product:id,name_ar,sku',
            'variant:id,name',
            'createdBy:id,name',
            'claims.createdBy:id,name',
            'claims.decidedBy:id,name',
        ]);

        return Inertia::render('Business/Sales/WarrantyShow', [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'warranty' => $this->serialize($warrantyModel),
            'canManage' => Gate::allows('manage', [Warranty::class, $businessModel, $warrantyModel]),
            'canClaim' => Gate::allows('claim', [Warranty::class, $businessModel, $warrantyModel]),
            'claimStatuses' => WarrantyClaim::STATUSES,
        ]);
    }

    public function update(UpdateWarrantyRequest $request, int $business, int $warranty): RedirectResponse|JsonResponse
    {
        $businessModel = self::accessibleBusiness($business);

        $warrantyModel = $this->warrantyInBusiness((int) $businessModel->getKey(), $warranty);

        Gate::authorize('update', [Warranty::class, $businessModel, $warrantyModel]);

        $updated = app(UpdateWarrantyAction::class)(
            $businessModel, $warrantyModel, $request->validated(), $request->user(),
        );

        if ($request->wantsJson()) {
            return response()->json(['warranty' => $updated]);
        }

        return redirect()
            ->route('businesses.sales.warranties.show', [
                'business' => $businessModel->getKey(),
                'warranty' => $warrantyModel->getKey(),
            ])
            ->with('success', __('warranty.updated'));
    }

    public function voidWarranty(Request $request, int $business, int $warranty): RedirectResponse|JsonResponse
    {
        $businessModel = self::accessibleBusiness($business);

        $warrantyModel = $this->warrantyInBusiness((int) $businessModel->getKey(), $warranty);

        Gate::authorize('manage', [Warranty::class, $businessModel, $warrantyModel]);

        $reason = (string) $request->input('void_reason', '');

        $voided = app(VoidWarrantyAction::class)(
            $businessModel, $warrantyModel, $reason, $request->user(),
        );

        if ($request->wantsJson()) {
            return response()->json(['warranty' => $voided]);
        }

        return redirect()
            ->route('businesses.sales.warranties.show', [
                'business' => $businessModel->getKey(),
                'warranty' => $warrantyModel->getKey(),
            ])
            ->with('success', __('warranty.voided'));
    }

    public function print(int $business, int $warranty): View
    {
        $businessModel = self::accessibleBusiness($business);

        $warrantyModel = $this->warrantyInBusiness((int) $businessModel->getKey(), $warranty);

        Gate::authorize('view', [Warranty::class, $businessModel, $warrantyModel]);

        $warrantyModel->load([
            'customer:id,name,code,phone',
            'salesInvoice:id,document_number,posted_at',
            'product:id,name_ar,sku',
            'variant:id,name',
        ]);

        return view('sales.warranties.print', [
            'business' => $businessModel,
            'warranty' => $warrantyModel,
        ]);
    }

    private function warrantyInBusiness(int $businessId, int $warrantyId): Warranty
    {
        return Warranty::query()
            ->where('business_id', $businessId)
            ->findOrFail($warrantyId);
    }

    /** @return array<string, mixed> */
    private function serialize(Warranty $warranty): array
    {
        return [
            'id' => $warranty->getKey(),
            'warranty_number' => $warranty->warranty_number,
            'status' => $warranty->status,
            'is_expired' => $warranty->isExpired(),
            'serial_number' => $warranty->serial_number,
            'lot_number' => $warranty->lot_number,
            'coverage_start_date' => $warranty->coverage_start_date->toDateString(),
            'coverage_end_date' => $warranty->coverage_end_date->toDateString(),
            'terms' => $warranty->terms,
            'void_reason' => $warranty->void_reason,
            'voided_at' => $warranty->voided_at?->toDateTimeString(),
            'customer' => $warranty->customer !== null ? [
                'id' => $warranty->customer->getKey(),
                'name' => $warranty->customer->name,
                'code' => $warranty->customer->code,
                'phone' => $warranty->customer->phone,
            ] : null,
            'invoice' => $warranty->salesInvoice !== null ? [
                'id' => $warranty->salesInvoice->getKey(),
                'document_number' => $warranty->salesInvoice->document_number,
                'status' => $warranty->salesInvoice->status,
                'total_amount' => $warranty->salesInvoice->total_amount,
                'posted_at' => $warranty->salesInvoice->posted_at?->toDateString(),
            ] : null,
            'line' => $warranty->salesInvoiceLine !== null ? [
                'id' => $warranty->salesInvoiceLine->getKey(),
                'unit_quantity' => $warranty->salesInvoiceLine->unit_quantity,
                'line_total' => $warranty->salesInvoiceLine->line_total,
            ] : null,
            'product' => $warranty->product !== null ? [
                'id' => $warranty->product->getKey(),
                'name_ar' => $warranty->product->name_ar,
                'sku' => $warranty->product->sku,
            ] : null,
            'variant' => $warranty->variant !== null ? [
                'id' => $warranty->variant->getKey(),
                'name' => $warranty->variant->name,
            ] : null,
            'created_by' => $warranty->createdBy !== null ? [
                'id' => $warranty->createdBy->getKey(),
                'name' => $warranty->createdBy->name,
            ] : null,
            'claims' => $warranty->claims->map(fn (WarrantyClaim $claim) => [
                'id' => $claim->getKey(),
                'status' => $claim->status,
                'description' => $claim->description,
                'resolution_notes' => $claim->resolution_notes,
                'created_by' => $claim->createdBy !== null ? [
                    'id' => $claim->createdBy->getKey(),
                    'name' => $claim->createdBy->name,
                ] : null,
                'decided_by' => $claim->decidedBy !== null ? [
                    'id' => $claim->decidedBy->getKey(),
                    'name' => $claim->decidedBy->name,
                ] : null,
                'decided_at' => $claim->decided_at?->toDateTimeString(),
                'created_at' => $claim->created_at?->toDateTimeString(),
            ])->values()->all(),
            'created_at' => $warranty->created_at?->toDateTimeString(),
        ];
    }
}
