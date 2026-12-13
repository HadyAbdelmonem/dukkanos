<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Controllers;

use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Inventory\Services\InventoryValuationService;
use App\Modules\Inventory\Services\StockReportService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The stock reports (F6.11): on hand,
 * low/out of stock, valuation, count
 * variances — plus the on-hand CSV
 * export.
 */
final class StockReportsController
{
    use ResolvesBusiness;
    use ResolvesViewableWarehouses;

    public function index(Request $request, int $business): Response
    {
        $businessModel = self::accessibleBusiness($business);

        $viewable = $this->viewableWarehouses($businessModel);
        $selected = $this->selectedWarehouse($viewable, $request->query('warehouse_id') !== null ? (int) $request->query('warehouse_id') : null);

        $warehouseId = $selected !== null ? (int) $selected->getKey() : null;

        if ($viewable->isEmpty()) {
            return Inertia::render('Business/Inventory/Reports', [
                'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
                'warehouses' => [],
                'warehouseId' => null,
                'needsWarehouse' => true,
                'onHand' => [],
                'lowStock' => [],
                'valuation' => [],
                'countVariances' => [],
            ]);
        }

        $reports = app(StockReportService::class);
        $warehouseIds = $this->scopedWarehouseIds($viewable, $selected);

        return Inertia::render('Business/Inventory/Reports', [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'warehouses' => $viewable->map(fn ($warehouse) => ['id' => $warehouse->getKey(), 'name' => $warehouse->name])->all(),
            'warehouseId' => $warehouseId,
            'needsWarehouse' => false,
            'onHand' => $reports->onHand($businessModel, $warehouseId, $warehouseIds),
            'lowStock' => $reports->lowStock($businessModel, $warehouseId, $warehouseIds),
            'valuation' => app(InventoryValuationService::class)->valuation($businessModel, $warehouseId, $warehouseIds),
            'countVariances' => $reports->countVariances($businessModel, $warehouseId, $warehouseIds),
        ]);
    }

    public function exportOnHand(Request $request, int $business): StreamedResponse
    {
        $businessModel = self::accessibleBusiness($business);

        $viewable = $this->viewableWarehouses($businessModel);
        $selected = $this->selectedWarehouse($viewable, $request->query('warehouse_id') !== null ? (int) $request->query('warehouse_id') : null);

        $rows = app(StockReportService::class)->onHand(
            $businessModel,
            $selected !== null ? (int) $selected->getKey() : null,
            $this->scopedWarehouseIds($viewable, $selected),
        );

        return response()->streamDownload(function () use ($rows): void {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['warehouse', 'product', 'on_hand', 'reserved', 'available', 'average_cost', 'value']);

            foreach ($rows as $row) {
                fputcsv($handle, [
                    $row['warehouse'],
                    $row['product'],
                    $row['on_hand'],
                    $row['reserved'],
                    $row['available'],
                    $row['average_cost'],
                    $row['value'],
                ]);
            }

            fclose($handle);
        }, 'stock-on-hand.csv', ['Content-Type' => 'text/csv']);
    }
}
