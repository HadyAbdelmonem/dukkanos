<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Purchasing\Models\SupplierRma;
use App\Modules\Purchasing\Services\SupplierRmaLineBuilder;
use App\Modules\Sales\Services\SalesReturnReferenceResolver;
use App\Shared\Audit\AuditLogger;
use App\Shared\Sequences\DocumentNumberService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Create a draft supplier RMA (F7.7).
 * A draft claims nothing — the goods
 * move to quarantine only when the RMA
 * is logged. The invoice must be posted;
 * the lines come from the builder (the
 * cost and the cap are the invoice
 * line's, never the client's).
 *
 * @param  array{supplier_id: int, warehouse_id: int, reason?: string|null, customer_return_reference?: string|null, warranty_until?: string|null, lines: list<array{purchase_invoice_line_id: int, unit_id?: int|null, unit_quantity: string, defect_description?: string|null, serial_number?: string|null}>}  $data
 */
final class CreateSupplierRmaAction extends Action
{
    public function __construct(
        private readonly SupplierRmaLineBuilder $builder,
    ) {}

    protected function handle(mixed ...$args): SupplierRma
    {
        /** @var Business $business */
        /** @var PurchaseInvoice $invoice */
        /** @var array $data */
        /** @var User $actor */
        [$business, $invoice, $data, $actor] = $args;

        $businessId = (int) $business->getKey();

        if (! $invoice->isPosted()) {
            throw ValidationException::withMessages([
                'purchase_invoice_id' => trans('purchasing.rma_invoice_not_posted'),
            ]);
        }

        $supplier = Supplier::query()
            ->where('business_id', $businessId)
            ->find($data['supplier_id']);

        if ($supplier === null || (int) $invoice->supplier_id !== (int) $supplier->getKey()) {
            throw ValidationException::withMessages([
                'supplier_id' => trans('purchasing.rma_supplier_mismatch'),
            ]);
        }

        $warehouse = Warehouse::query()
            ->where('business_id', $businessId)
            ->find($data['warehouse_id']);

        if ($warehouse === null) {
            throw ValidationException::withMessages([
                'warehouse_id' => trans('stock.warehouse_foreign'),
            ]);
        }

        $built = $this->builder->build($business, $invoice, $data['lines']);

        return DB::transaction(function () use ($business, $businessId, $supplier, $warehouse, $invoice, $data, $actor, $built): SupplierRma {
            $rma = SupplierRma::create([
                'business_id' => $businessId,
                'supplier_id' => $supplier->getKey(),
                'warehouse_id' => $warehouse->getKey(),
                'document_number' => app(DocumentNumberService::class)->next($businessId, null, 'supplier_rma', 'RMA-', 4),
                'status' => SupplierRma::STATUS_DRAFT,
                'reason' => $data['reason'] ?? null,
                'customer_return_reference' => $data['customer_return_reference'] ?? null,
                'sales_return_id' => app(SalesReturnReferenceResolver::class)->resolveId($business, $data['customer_return_reference'] ?? null),
                'warranty_until' => $data['warranty_until'] ?? null,
                'created_by' => $actor->getKey(),
            ]);

            foreach ($built as $line) {
                $rma->lines()->create($line);
            }

            AuditLogger::record('purchasing.rma_created', $rma, [
                'document_number' => $rma->document_number,
                'purchase_invoice_id' => $invoice->getKey(),
            ], $actor, $businessId);

            return $rma;
        });
    }
}
