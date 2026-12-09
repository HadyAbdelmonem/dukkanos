<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Services\PurchaseInvoiceLineResolver;
use App\Shared\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Updates a DRAFT purchase order (F7.2):
 * the header (supplier / warehouse /
 * branch / notes) and the full line set
 * (replaced wholesale — the same rule as
 * the F7.1 invoice update). Anything
 * beyond draft refuses: an approved order
 * is a commitment, a pending order is
 * awaiting a decision, a received order
 * has goods behind it.
 *
 * @param  array{supplier_id?: int, warehouse_id?: int|null, branch_id?: int|null, notes?: string|null, expected_delivery_date?: string|null, payment_terms?: string|null, currency?: string|null, lines?: list<array{product_id: int, variant_id?: int|null, unit_id?: int|null, unit_quantity: string, unit_cost: string}>}  $data
 */
final class UpdatePurchaseOrderAction extends Action
{
    public function __construct(
        private readonly PurchaseInvoiceLineResolver $resolver,
    ) {}

    protected function handle(mixed ...$args): mixed
    {
        /** @var Business $business */
        /** @var PurchaseOrder $order */
        /** @var array{supplier_id?: int, warehouse_id?: int|null, branch_id?: int|null, notes?: string|null, expected_delivery_date?: string|null, payment_terms?: string|null, currency?: string|null, lines?: list<array{product_id: int, variant_id?: int|null, unit_id?: int|null, unit_quantity: string, unit_cost: string}>} $data */
        /** @var User $actor */
        [$business, $order, $data, $actor] = $args;

        $businessId = (int) $business->getKey();

        if (! $order->isDraft()) {
            throw ValidationException::withMessages([
                'status' => trans('purchasing.order_not_draft'),
            ]);
        }

        $supplierId = array_key_exists('supplier_id', $data) ? (int) $data['supplier_id'] : (int) $order->supplier_id;

        $supplier = Supplier::query()
            ->where('business_id', $businessId)
            ->find($supplierId);

        if ($supplier === null) {
            throw ValidationException::withMessages([
                'supplier_id' => trans('purchasing.supplier_foreign'),
            ]);
        }

        if ($supplier->isBlocked()) {
            throw ValidationException::withMessages([
                'supplier_id' => trans('purchasing.supplier_blocked'),
            ]);
        }

        $warehouseId = array_key_exists('warehouse_id', $data)
            ? (($data['warehouse_id'] ?? null) !== null ? (int) $data['warehouse_id'] : null)
            : $order->warehouse_id;

        if ($warehouseId !== null) {
            $warehouse = Warehouse::query()
                ->where('business_id', $businessId)
                ->find($warehouseId);

            if ($warehouse === null) {
                throw ValidationException::withMessages([
                    'warehouse_id' => trans('purchasing.warehouse_foreign'),
                ]);
            }
        }

        $branchId = array_key_exists('branch_id', $data)
            ? (($data['branch_id'] ?? null) !== null ? (int) $data['branch_id'] : null)
            : $order->branch_id;

        if ($branchId !== null && ! $business->branches()->whereKey($branchId)->exists()) {
            throw ValidationException::withMessages([
                'branch_id' => trans('purchasing.branch_foreign'),
            ]);
        }

        $resolved = null;

        if (array_key_exists('lines', $data)) {
            if ($data['lines'] === []) {
                throw ValidationException::withMessages([
                    'lines' => trans('purchasing.lines_empty'),
                ]);
            }

            $resolved = $this->resolver->resolve($business, $data['lines']);
        }

        return DB::transaction(function () use ($order, $data, $actor, $businessId, $supplier, $warehouseId, $branchId, $resolved): PurchaseOrder {
            $order->update([
                'supplier_id' => $supplier->getKey(),
                'warehouse_id' => $warehouseId,
                'branch_id' => $branchId,
                'notes' => array_key_exists('notes', $data) ? $data['notes'] : $order->notes,
                'expected_delivery_date' => array_key_exists('expected_delivery_date', $data) ? $data['expected_delivery_date'] : $order->expected_delivery_date,
                'payment_terms' => array_key_exists('payment_terms', $data) ? $data['payment_terms'] : $order->payment_terms,
                'currency' => array_key_exists('currency', $data) && ($data['currency'] ?? null) !== null
                    ? strtoupper((string) $data['currency'])
                    : $order->currency,
            ]);

            if ($resolved !== null) {
                $order->lines()->delete();

                foreach ($resolved as $line) {
                    $order->lines()->create([
                        'product_id' => $line['product']->getKey(),
                        'variant_id' => $line['variant_id'],
                        'unit_id' => $line['unit_id'],
                        'unit_quantity' => $line['unit_quantity'],
                        'conversion_factor_snapshot' => $line['conversion_factor'],
                        'base_quantity' => $line['base_quantity'],
                        'unit_cost' => $line['unit_cost'],
                    ]);
                }
            }

            AuditLogger::record('purchasing.order_updated', $order, [
                'document_number' => $order->document_number,
            ], $actor, $businessId);

            return $order->fresh();
        });
    }
}
