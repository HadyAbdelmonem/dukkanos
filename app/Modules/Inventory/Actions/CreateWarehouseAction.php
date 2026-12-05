<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Parties\Models\Supplier;
use App\Shared\Audit\AuditLogger;
use Illuminate\Validation\ValidationException;

/**
 * Creates a warehouse (F6.1): the branch
 * must belong to the business, the type
 * must be one of the five. A consignment
 * warehouse (F15.3) belongs to exactly one
 * supplier — the consignor, who owns the
 * stock until it is sold.
 *
 * @param  array{name: string, branch_id: int, warehouse_type?: string, supplier_id?: int|null}  $data
 */
final class CreateWarehouseAction extends Action
{
    protected function handle(mixed ...$args): Warehouse
    {
        /** @var Business $business */
        /** @var array{name: string, branch_id: int, warehouse_type?: string, supplier_id?: int|null} $data */
        /** @var User $actor */
        [$business, $data, $actor] = $args;

        $branch = $business->branches()->whereKey($data['branch_id'])->first();

        if ($branch === null) {
            throw ValidationException::withMessages([
                'branch_id' => trans('warehouses.branch_foreign'),
            ]);
        }

        $type = $data['warehouse_type'] ?? Warehouse::TYPE_SELLABLE;

        if (! in_array($type, Warehouse::TYPES, true)) {
            throw ValidationException::withMessages([
                'warehouse_type' => trans('warehouses.type_unknown'),
            ]);
        }

        $supplierId = ($data['supplier_id'] ?? null) !== null ? (int) $data['supplier_id'] : null;

        if ($type === Warehouse::TYPE_CONSIGNMENT) {
            if ($supplierId === null) {
                throw ValidationException::withMessages([
                    'supplier_id' => trans('warehouses.supplier_required'),
                ]);
            }

            $supplier = Supplier::query()->where('business_id', $business->getKey())->find($supplierId);

            if ($supplier === null) {
                throw ValidationException::withMessages([
                    'supplier_id' => trans('warehouses.supplier_foreign'),
                ]);
            }
        } elseif ($supplierId !== null) {
            throw ValidationException::withMessages([
                'supplier_id' => trans('warehouses.supplier_not_allowed'),
            ]);
        }

        $warehouse = Warehouse::create([
            'business_id' => $business->getKey(),
            'branch_id' => $branch->getKey(),
            'name' => $data['name'],
            'warehouse_type' => $type,
            'supplier_id' => $supplierId,
            'status' => Warehouse::STATUS_ACTIVE,
        ]);

        AuditLogger::record('warehouse.created', $warehouse, [
            'name' => $warehouse->name,
            'warehouse_type' => $warehouse->warehouse_type,
        ]);

        return $warehouse;
    }
}
