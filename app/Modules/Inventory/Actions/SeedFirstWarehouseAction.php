<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessSettings;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\Warehouse;
use App\Shared\Audit\AuditLogger;

/**
 * Seeds the first warehouse from the
 * first-run wizard's `first_warehouse_name`
 * (F6.1, the F6 half of E3.15): it creates
 * the warehouse (type sellable, the
 * business's first branch) only when the
 * business has NO warehouse yet — a second
 * call creates nothing.
 */
final class SeedFirstWarehouseAction extends Action
{
    protected function handle(mixed ...$args): ?Warehouse
    {
        /** @var Business $business */
        /** @var User $actor */
        [$business, $actor] = $args;

        if (Warehouse::query()->where('business_id', $business->getKey())->exists()) {
            return null;
        }

        $settings = BusinessSettings::query()->where('business_id', $business->getKey())->first();

        $name = $settings?->first_warehouse_name;

        if ($name === null || $name === '') {
            return null;
        }

        $branch = $business->branches()->orderBy('id')->first();

        if ($branch === null) {
            return null;
        }

        $warehouse = Warehouse::create([
            'business_id' => $business->getKey(),
            'branch_id' => $branch->getKey(),
            'name' => $name,
            'warehouse_type' => Warehouse::TYPE_SELLABLE,
            'status' => Warehouse::STATUS_ACTIVE,
        ]);

        AuditLogger::record('warehouse.seeded', $warehouse, [
            'name' => $warehouse->name,
        ]);

        return $warehouse;
    }
}
