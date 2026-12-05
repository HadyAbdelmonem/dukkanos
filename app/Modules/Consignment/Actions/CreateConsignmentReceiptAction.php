<?php

declare(strict_types=1);

namespace App\Modules\Consignment\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Models\Product;
use App\Modules\Consignment\Models\ConsignmentReceipt;
use App\Modules\Consignment\Models\ConsignmentReceiptLine;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Parties\Models\Supplier;
use App\Shared\Audit\AuditLogger;
use App\Shared\Sequences\DocumentNumberService;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creates a consignment receipt draft (F15.3 D2): the
 * supplier + warehouse must belong to the business, the
 * warehouse must be a consignment warehouse OF THAT
 * supplier, and every line's product must belong to the
 * business with quantity > 0 and agreed cost >= 0. The
 * lines are the lots; their `quantity_remaining` starts
 * at 0 and is set to the quantity on receiving.
 */
final class CreateConsignmentReceiptAction extends Action
{
    protected function handle(mixed ...$args): ConsignmentReceipt
    {
        /** @var Business $business */
        /** @var array{supplier_id: int, warehouse_id: int, notes?: string|null, lines: list<array{product_id: int, variant_id?: int|null, unit_id?: int|null, quantity: string, agreed_unit_cost: string}>} $data */
        /** @var User $actor */
        [$business, $data, $actor] = $args;

        $businessId = (int) $business->getKey();

        $supplier = Supplier::query()->where('business_id', $businessId)->find((int) $data['supplier_id']);

        if ($supplier === null) {
            throw ValidationException::withMessages([
                'supplier_id' => trans('consignment.supplier_foreign'),
            ]);
        }

        $warehouse = Warehouse::query()->where('business_id', $businessId)->find((int) $data['warehouse_id']);

        if ($warehouse === null || ! $warehouse->isConsignment() || (int) $warehouse->supplier_id !== (int) $supplier->getKey()) {
            throw ValidationException::withMessages([
                'warehouse_id' => trans('consignment.warehouse_not_consignment'),
            ]);
        }

        if ($data['lines'] === []) {
            throw ValidationException::withMessages([
                'lines' => trans('consignment.lines_required'),
            ]);
        }

        $lines = [];

        foreach ($data['lines'] as $index => $line) {
            $product = Product::query()->where('business_id', $businessId)->find((int) $line['product_id']);

            if ($product === null) {
                throw ValidationException::withMessages([
                    'lines' => trans('consignment.product_foreign'),
                ]);
            }

            if (! BigDecimal::of((string) $line['quantity'])->isPositive()) {
                throw ValidationException::withMessages([
                    'lines' => trans('consignment.quantity_positive'),
                ]);
            }

            if (BigDecimal::of((string) $line['agreed_unit_cost'])->isNegative()) {
                throw ValidationException::withMessages([
                    'lines' => trans('consignment.cost_negative'),
                ]);
            }

            $lines[] = [
                'product' => $product,
                'variant_id' => $line['variant_id'] ?? null,
                'unit_id' => $line['unit_id'] ?? null,
                'quantity' => (string) $line['quantity'],
                'agreed_unit_cost' => (string) $line['agreed_unit_cost'],
                'sort_order' => $index,
            ];
        }

        $documentNumber = app(DocumentNumberService::class)->next($businessId, null, 'consignment_receipt', 'CR-', 4);

        return DB::transaction(function () use ($businessId, $supplier, $warehouse, $documentNumber, $data, $lines, $actor): ConsignmentReceipt {
            $receipt = ConsignmentReceipt::query()->create([
                'business_id' => $businessId,
                'supplier_id' => (int) $supplier->getKey(),
                'warehouse_id' => (int) $warehouse->getKey(),
                'document_number' => $documentNumber,
                'status' => ConsignmentReceipt::STATUS_DRAFT,
                'notes' => $data['notes'] ?? null,
                'created_by' => (int) $actor->getKey(),
            ]);

            foreach ($lines as $line) {
                ConsignmentReceiptLine::query()->create([
                    'consignment_receipt_id' => (int) $receipt->getKey(),
                    'product_id' => (int) $line['product']->getKey(),
                    'variant_id' => $line['variant_id'],
                    'unit_id' => $line['unit_id'],
                    'quantity' => $line['quantity'],
                    'agreed_unit_cost' => $line['agreed_unit_cost'],
                    'quantity_remaining' => '0.000',
                    'sort_order' => $line['sort_order'],
                ]);
            }

            AuditLogger::record('consignment.receipt_created', $receipt, [
                'document_number' => $documentNumber,
                'supplier_id' => (int) $supplier->getKey(),
                'warehouse_id' => (int) $warehouse->getKey(),
            ], $actor, $businessId);

            return $receipt->fresh();
        });
    }
}
