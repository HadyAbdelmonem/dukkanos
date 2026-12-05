<?php

declare(strict_types=1);

namespace App\Modules\Consignment\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Consignment\Models\ConsignmentReceiptLine;
use App\Modules\Consignment\Models\ConsignmentReturn;
use App\Modules\Consignment\Models\ConsignmentReturnLine;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Parties\Models\Supplier;
use App\Shared\Audit\AuditLogger;
use App\Shared\Sequences\DocumentNumberService;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creates an unsold-return draft (F15.3 D4): the supplier
 * + warehouse must belong to the business, the warehouse
 * must be a consignment warehouse OF THAT supplier, and
 * every line names a lot (a receipt line of that
 * warehouse) with a positive quantity. The quantity is
 * NOT checked against the lot here — posting checks it
 * against the lot's remaining quantity.
 */
final class CreateConsignmentReturnAction extends Action
{
    protected function handle(mixed ...$args): ConsignmentReturn
    {
        /** @var Business $business */
        /** @var array{supplier_id: int, warehouse_id: int, reason?: string|null, lines: list<array{consignment_receipt_line_id: int, quantity: string}>} $data */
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
            $lot = ConsignmentReceiptLine::query()
                ->join('consignment_receipts', 'consignment_receipts.id', '=', 'consignment_receipt_lines.consignment_receipt_id')
                ->where('consignment_receipts.business_id', $businessId)
                ->where('consignment_receipts.warehouse_id', (int) $warehouse->getKey())
                ->where('consignment_receipts.status', 'received')
                ->where('consignment_receipt_lines.id', (int) $line['consignment_receipt_line_id'])
                ->select('consignment_receipt_lines.*')
                ->first();

            if ($lot === null) {
                throw ValidationException::withMessages([
                    'lines' => trans('consignment.lot_foreign'),
                ]);
            }

            if (! BigDecimal::of((string) $line['quantity'])->isPositive()) {
                throw ValidationException::withMessages([
                    'lines' => trans('consignment.quantity_positive'),
                ]);
            }

            $lines[] = [
                'lot' => $lot,
                'quantity' => (string) $line['quantity'],
                'sort_order' => $index,
            ];
        }

        $documentNumber = app(DocumentNumberService::class)->next($businessId, null, 'consignment_return', 'CRT-', 4);

        return DB::transaction(function () use ($businessId, $supplier, $warehouse, $documentNumber, $data, $lines, $actor): ConsignmentReturn {
            $consignmentReturn = ConsignmentReturn::query()->create([
                'business_id' => $businessId,
                'supplier_id' => (int) $supplier->getKey(),
                'warehouse_id' => (int) $warehouse->getKey(),
                'document_number' => $documentNumber,
                'status' => ConsignmentReturn::STATUS_DRAFT,
                'reason' => $data['reason'] ?? null,
                'created_by' => (int) $actor->getKey(),
            ]);

            foreach ($lines as $line) {
                ConsignmentReturnLine::query()->create([
                    'consignment_return_id' => (int) $consignmentReturn->getKey(),
                    'consignment_receipt_line_id' => (int) $line['lot']->getKey(),
                    'quantity' => $line['quantity'],
                    'sort_order' => $line['sort_order'],
                ]);
            }

            AuditLogger::record('consignment.return_created', $consignmentReturn, [
                'document_number' => $documentNumber,
                'supplier_id' => (int) $supplier->getKey(),
                'warehouse_id' => (int) $warehouse->getKey(),
            ], $actor, $businessId);

            return $consignmentReturn->fresh();
        });
    }
}
