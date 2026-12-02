<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Controllers;

use App\Modules\Business\Models\Business;
use App\Modules\Inventory\Models\Warehouse;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Gate;

/**
 * The warehouse selector for the
 * read-only stock reports (F6.11):
 * only the warehouses the user can
 * `viewStock` (the F6.1 index
 * pattern). An empty list → 403.
 */
trait ResolvesViewableWarehouses
{
    /** @return Collection<int, Warehouse> */
    private function viewableWarehouses(Business $business): Collection
    {
        /** @var Collection<int, Warehouse> $warehouses */
        $warehouses = $business->warehouses()->orderBy('id')->get();

        $viewable = $warehouses->filter(fn (Warehouse $warehouse): bool => Gate::allows('viewStock', $warehouse));

        if ($viewable->isEmpty()) {
            abort(403);
        }

        return $viewable->values();
    }

    /**
     * The selected warehouse, or null
     * for all viewable warehouses. A
     * warehouse outside the viewable
     * list is refused.
     *
     * @param  Collection<int, Warehouse>  $viewable
     */
    private function selectedWarehouse(Collection $viewable, ?int $warehouseId): ?Warehouse
    {
        if ($warehouseId === null) {
            return null;
        }

        $warehouse = $viewable->first(fn (Warehouse $candidate): bool => (int) $candidate->getKey() === $warehouseId);

        if ($warehouse === null) {
            abort(403);
        }

        return $warehouse;
    }
}
