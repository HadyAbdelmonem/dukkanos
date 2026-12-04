<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Purchasing\Models\SupplierRma;
use App\Modules\Purchasing\Services\SupplierRmaLineBuilder;
use App\Modules\Sales\Services\SalesReturnReferenceResolver;
use App\Shared\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Edit a DRAFT RMA (F7.7). The lines are
 * replaced wholesale (the builder
 * recomputes the cost and the cap, with
 * this RMA excluded from the claimed
 * quantities). A logged RMA is never
 * edited — its goods are already in
 * quarantine.
 *
 * @param  array{warehouse_id?: int|null, reason?: string|null, customer_return_reference?: string|null, warranty_until?: string|null, lines?: list<array{purchase_invoice_line_id: int, unit_id?: int|null, unit_quantity: string, defect_description?: string|null, serial_number?: string|null}>}  $data
 */
final class UpdateSupplierRmaAction extends Action
{
    public function __construct(
        private readonly SupplierRmaLineBuilder $builder,
    ) {}

    protected function handle(mixed ...$args): SupplierRma
    {
        /** @var Business $business */
        /** @var SupplierRma $rma */
        /** @var PurchaseInvoice $invoice */
        /** @var array $data */
        /** @var User $actor */
        [$business, $rma, $invoice, $data, $actor] = $args;

        if (! $rma->isDraft()) {
            throw ValidationException::withMessages([
                'status' => trans('purchasing.rma_not_draft'),
            ]);
        }

        $businessId = (int) $business->getKey();
        $built = null;

        if (array_key_exists('lines', $data)) {
            $built = $this->builder->build($business, $invoice, $data['lines'], (int) $rma->getKey());
        }

        if (array_key_exists('warehouse_id', $data) && $data['warehouse_id'] !== null) {
            $warehouse = Warehouse::query()
                ->where('business_id', $businessId)
                ->find((int) $data['warehouse_id']);

            if ($warehouse === null) {
                throw ValidationException::withMessages([
                    'warehouse_id' => trans('stock.warehouse_foreign'),
                ]);
            }
        }

        return DB::transaction(function () use ($business, $rma, $data, $actor, $businessId, $built): SupplierRma {
            $rma->update([
                'warehouse_id' => array_key_exists('warehouse_id', $data) && $data['warehouse_id'] !== null
                    ? (int) $data['warehouse_id']
                    : $rma->warehouse_id,
                'reason' => array_key_exists('reason', $data) ? $data['reason'] : $rma->reason,
                'customer_return_reference' => array_key_exists('customer_return_reference', $data)
                    ? $data['customer_return_reference']
                    : $rma->customer_return_reference,
                'sales_return_id' => array_key_exists('customer_return_reference', $data)
                    ? app(SalesReturnReferenceResolver::class)->resolveId($business, $data['customer_return_reference'])
                    : $rma->sales_return_id,
                'warranty_until' => array_key_exists('warranty_until', $data) ? $data['warranty_until'] : $rma->warranty_until,
            ]);

            if ($built !== null) {
                $rma->lines()->delete();

                foreach ($built as $line) {
                    $rma->lines()->create($line);
                }
            }

            AuditLogger::record('purchasing.rma_updated', $rma, [
                'document_number' => $rma->document_number,
            ], $actor, $businessId);

            return $rma->fresh();
        });
    }
}
