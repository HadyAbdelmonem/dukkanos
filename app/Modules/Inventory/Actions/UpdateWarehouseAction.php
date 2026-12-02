<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\Warehouse;
use App\Shared\Audit\AuditLogger;
use Illuminate\Validation\ValidationException;

/**
 * Updates a warehouse (F6.1): the name
 * and the type may change; the branch is
 * immutable once set (the cash-account
 * precedent, F5.4/F5.7).
 *
 * @param  array{name?: string, warehouse_type?: string, branch_id?: int}  $data
 */
final class UpdateWarehouseAction extends Action
{
    protected function handle(mixed ...$args): Warehouse
    {
        /** @var Business $business */
        /** @var Warehouse $warehouse */
        /** @var array{name?: string, warehouse_type?: string, branch_id?: int} $data */
        /** @var User $actor */
        [$business, $warehouse, $data, $actor] = $args;

        if ((int) $warehouse->business_id !== (int) $business->getKey()) {
            throw ValidationException::withMessages([
                'warehouse' => trans('warehouses.warehouse_foreign'),
            ]);
        }

        if (isset($data['branch_id']) && (int) $data['branch_id'] !== (int) $warehouse->branch_id) {
            throw ValidationException::withMessages([
                'branch_id' => trans('warehouses.branch_immutable'),
            ]);
        }

        $type = $data['warehouse_type'] ?? $warehouse->warehouse_type;

        if (! in_array($type, Warehouse::TYPES, true)) {
            throw ValidationException::withMessages([
                'warehouse_type' => trans('warehouses.type_unknown'),
            ]);
        }

        $warehouse->update([
            'name' => $data['name'] ?? $warehouse->name,
            'warehouse_type' => $type,
        ]);

        AuditLogger::record('warehouse.updated', $warehouse, [
            'name' => $warehouse->name,
            'warehouse_type' => $warehouse->warehouse_type,
        ]);

        return $warehouse;
    }
}
