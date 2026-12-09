<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Controllers;

use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Catalog\Models\Product;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Services\ItemCardService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The item card (كارت الصنف, F6.11):
 * one product's movement history with
 * the running balance and valuation,
 * plus the CSV export.
 */
final class ItemCardController
{
    use ResolvesBusiness;
    use ResolvesViewableWarehouses;

    public function show(Request $request, int $business, int $product): Response
    {
        $businessModel = self::accessibleBusiness($business);

        $productModel = Product::query()
            ->where('business_id', $businessModel->getKey())
            ->findOrFail($product);

        $viewable = $this->viewableWarehouses($businessModel);
        $selected = $this->selectedWarehouse($viewable, $request->query('warehouse_id') !== null ? (int) $request->query('warehouse_id') : null);

        $card = app(ItemCardService::class)->card(
            $businessModel,
            (int) $productModel->getKey(),
            $selected !== null ? (int) $selected->getKey() : null,
            $request->query('from'),
            $request->query('to'),
            $request->query('movement_type'),
        );

        return Inertia::render('Business/Inventory/ItemCard', [
            'business' => ['id' => $businessModel->getKey(), 'name' => $businessModel->name],
            'product' => ['id' => $productModel->getKey(), 'name_ar' => $productModel->name_ar],
            'warehouses' => $viewable->map(fn ($warehouse) => ['id' => $warehouse->getKey(), 'name' => $warehouse->name])->all(),
            'warehouseId' => $selected !== null ? (int) $selected->getKey() : null,
            'from' => $request->query('from'),
            'to' => $request->query('to'),
            'movementType' => $request->query('movement_type'),
            'movementTypes' => StockMovement::TYPES,
            'card' => $card,
        ]);
    }

    public function export(Request $request, int $business, int $product): StreamedResponse
    {
        $businessModel = self::accessibleBusiness($business);

        $productModel = Product::query()
            ->where('business_id', $businessModel->getKey())
            ->findOrFail($product);

        $viewable = $this->viewableWarehouses($businessModel);
        $selected = $this->selectedWarehouse($viewable, $request->query('warehouse_id') !== null ? (int) $request->query('warehouse_id') : null);

        $card = app(ItemCardService::class)->card(
            $businessModel,
            (int) $productModel->getKey(),
            $selected !== null ? (int) $selected->getKey() : null,
            $request->query('from'),
            $request->query('to'),
            $request->query('movement_type'),
        );

        $filename = 'item-card-'.$productModel->getKey().'.csv';

        return response()->streamDownload(function () use ($card): void {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['movement_id', 'created_at', 'warehouse', 'movement_type', 'source_number', 'quantity_in', 'quantity_out', 'running_balance', 'unit_cost', 'valuation', 'created_by']);

            foreach ($card['rows'] as $row) {
                fputcsv($handle, [
                    $row['movement_id'],
                    $row['created_at'],
                    $row['warehouse'],
                    $row['movement_type'],
                    $row['source_number'],
                    $row['quantity_in'],
                    $row['quantity_out'],
                    $row['running_balance'],
                    $row['unit_cost'],
                    $row['valuation'],
                    $row['created_by'],
                ]);
            }

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }
}
