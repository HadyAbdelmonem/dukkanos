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
 * Sets a warehouse's status (F6.1):
 * active ↔ archived. There is no delete
 * endpoint — archive instead (the
 * cash-account precedent). Archiving a
 * warehouse that holds stock is refused;
 * the stock check lands with F6.2's
 * balances (recorded residual).
 */
final class SetWarehouseStatusAction extends Action
{
    protected function handle(mixed ...$args): Warehouse
    {
        /** @var Business $business */
        /** @var Warehouse $warehouse */
        /** @var string $status */
        /** @var User $actor */
        [$business, $warehouse, $status, $actor] = $args;

        if ((int) $warehouse->business_id !== (int) $business->getKey()) {
            throw ValidationException::withMessages([
                'warehouse' => trans('warehouses.warehouse_foreign'),
            ]);
        }

        if (! in_array($status, Warehouse::STATUSES, true)) {
            throw ValidationException::withMessages([
                'status' => trans('warehouses.status_unknown'),
            ]);
        }

        if ($warehouse->status === $status) {
            throw ValidationException::withMessages([
                'status' => trans('warehouses.status_redundant'),
            ]);
        }

        $warehouse->update(['status' => $status]);

        AuditLogger::record('warehouse.status_changed', $warehouse, [
            'status' => $warehouse->status,
        ]);

        return $warehouse;
    }
}
