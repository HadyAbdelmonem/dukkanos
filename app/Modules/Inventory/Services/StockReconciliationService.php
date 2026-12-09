<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Services;

use App\Modules\Accounting\Models\JournalEntryLine;
use App\Modules\Accounting\Support\AccountMappingResolver;
use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Models\Product;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\StockReservation;
use App\Modules\Inventory\Models\StockTransfer;
use App\Modules\Inventory\Models\Warehouse;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;

/**
 * The reconciliation report (F6.10):
 * ledger-derived vs balance table vs
 * inventory GL, plus the informational
 * sections (in-transit gap, short
 * quantities, provisional leftovers).
 * Read-only — it never writes.
 */
final class StockReconciliationService
{
    /**
     * @return array{
     *   keys: list<array{warehouse_id: int, warehouse: string|null, product_id: int, product: string|null, sku: string|null, variant_id: int|null, ledger_quantity: string, balance_quantity: string, difference: string, reserved_balance: string, reserved_calculated: string, reserved_difference: string, status: string}>,
     *   drifted_keys: int,
     *   valuation_total: string,
     *   gl_inventory_balance: string|null,
     *   valuation_difference: string|null,
     *   in_transit: list<array{transfer_number: string, product_id: int, product: string|null, sku: string|null, quantity: string}>,
     *   short_quantities: list<array{transfer_number: string, product_id: int, product: string|null, sku: string|null, quantity: string}>,
     *   provisional: list<array{warehouse_id: int, warehouse: string|null, product_id: int, product: string|null, sku: string|null, variant_id: int|null, provisional_quantity: string, provisional_cost: string}>
     * }
     */
    public function reconcile(Business $business, ?int $warehouseId = null): array
    {
        $businessId = (int) $business->getKey();

        $keys = $this->keyReport($businessId, $warehouseId);

        $valuation = app(InventoryValuationService::class)->valuation($business, $warehouseId);
        $glBalance = $this->glInventoryBalance($business);

        $valuationDifference = $glBalance === null
            ? null
            : (string) BigDecimal::of($valuation['total'])
                ->minus(BigDecimal::of($glBalance))
                ->toScale(4, RoundingMode::HalfUp);

        $inTransit = $this->inTransit($businessId, $warehouseId);
        $shortQuantities = $this->shortQuantities($businessId, $warehouseId);
        $provisional = $this->provisional($businessId, $warehouseId);

        // Display names for every section, so the page never
        // shows a bare product/warehouse id.
        $productIds = collect($keys)->pluck('product_id')
            ->merge(collect($inTransit)->pluck('product_id'))
            ->merge(collect($shortQuantities)->pluck('product_id'))
            ->merge(collect($provisional)->pluck('product_id'))
            ->unique()->all();
        $warehouseIds = collect($keys)->pluck('warehouse_id')
            ->merge(collect($provisional)->pluck('warehouse_id'))
            ->unique()->all();
        $products = Product::query()->where('business_id', $businessId)
            ->whereIn('id', $productIds)->get(['id', 'name_ar', 'sku'])->keyBy('id');
        $warehouses = Warehouse::query()->where('business_id', $businessId)
            ->whereIn('id', $warehouseIds)->pluck('name', 'id');
        $withProduct = function (array $row) use ($products): array {
            $product = $products->get($row['product_id']);
            $row['product'] = $product !== null ? $product->name_ar : null;
            $row['sku'] = $product !== null ? $product->sku : null;

            return $row;
        };
        $keys = array_map(function (array $row) use ($withProduct, $warehouses): array {
            $row = $withProduct($row);
            $row['warehouse'] = $warehouses->get($row['warehouse_id']);

            return $row;
        }, $keys);
        $provisional = array_map(function (array $row) use ($withProduct, $warehouses): array {
            $row = $withProduct($row);
            $row['warehouse'] = $warehouses->get($row['warehouse_id']);

            return $row;
        }, $provisional);
        $inTransit = array_map($withProduct, $inTransit);
        $shortQuantities = array_map($withProduct, $shortQuantities);

        return [
            'keys' => $keys,
            'drifted_keys' => count(array_filter($keys, fn (array $key): bool => $key['status'] === 'drift')),
            'valuation_total' => $valuation['total'],
            'gl_inventory_balance' => $glBalance,
            'valuation_difference' => $valuationDifference,
            'in_transit' => $inTransit,
            'short_quantities' => $shortQuantities,
            'provisional' => $provisional,
        ];
    }

    /**
     * @return list<array{warehouse_id: int, product_id: int, variant_id: int|null, ledger_quantity: string, balance_quantity: string, difference: string, reserved_balance: string, reserved_calculated: string, reserved_difference: string, status: string}>
     */
    private function keyReport(int $businessId, ?int $warehouseId): array
    {
        // The union of keys from the ledger
        // and from the balance table.
        $ledgerKeys = StockMovement::query()
            ->select('warehouse_id', 'product_id', 'variant_id')
            ->where('business_id', $businessId)
            ->when($warehouseId !== null, fn ($query) => $query->where('warehouse_id', $warehouseId))
            ->distinct()
            ->get();

        $balanceRows = StockBalance::query()
            ->where('business_id', $businessId)
            ->when($warehouseId !== null, fn ($query) => $query->where('warehouse_id', $warehouseId))
            ->get();

        $byKey = [];

        foreach ($ledgerKeys as $row) {
            $hash = $row->warehouse_id.':'.$row->product_id.':'.($row->variant_id ?? 0);
            $byKey[$hash] = [
                'warehouse_id' => (int) $row->warehouse_id,
                'product_id' => (int) $row->product_id,
                'variant_id' => $row->variant_id !== null ? (int) $row->variant_id : null,
            ];
        }

        foreach ($balanceRows as $row) {
            $hash = $row->warehouse_id.':'.$row->product_id.':'.($row->variant_key ?? 0);
            $byKey[$hash] = [
                'warehouse_id' => (int) $row->warehouse_id,
                'product_id' => (int) $row->product_id,
                'variant_id' => $row->variant_id !== null ? (int) $row->variant_id : null,
            ];
        }

        ksort($byKey);

        $report = [];

        foreach ($byKey as $key) {
            $ledger = StockMovement::ledgerBalance($businessId, $key['warehouse_id'], $key['product_id'], $key['variant_id']);

            $balance = StockBalance::balanceFor($businessId, $key['warehouse_id'], $key['product_id'], $key['variant_id']);

            $difference = (string) BigDecimal::of($ledger)
                ->minus(BigDecimal::of($balance->on_hand))
                ->toScale(3, RoundingMode::HalfUp);

            $reservedCalculated = $this->reservedCalculated($businessId, $key['warehouse_id'], $key['product_id'], $key['variant_id']);
            $reservedBalance = (string) BigDecimal::of($balance->reserved ?? '0.000')->toScale(3, RoundingMode::HalfUp);

            $reservedDifference = (string) BigDecimal::of($reservedCalculated)
                ->minus(BigDecimal::of($reservedBalance))
                ->toScale(3, RoundingMode::HalfUp);

            $report[] = [
                'warehouse_id' => $key['warehouse_id'],
                'product_id' => $key['product_id'],
                'variant_id' => $key['variant_id'],
                'ledger_quantity' => $ledger,
                'balance_quantity' => (string) BigDecimal::of($balance->on_hand)->toScale(3, RoundingMode::HalfUp),
                'difference' => $difference,
                'reserved_balance' => $reservedBalance,
                'reserved_calculated' => $reservedCalculated,
                'reserved_difference' => $reservedDifference,
                'status' => $difference === '0.000' && $reservedDifference === '0.000' ? 'match' : 'drift',
            ];
        }

        return $report;
    }

    private function reservedCalculated(int $businessId, int $warehouseId, int $productId, ?int $variantId): string
    {
        $sum = StockReservation::query()
            ->where('business_id', $businessId)
            ->where('warehouse_id', $warehouseId)
            ->where('product_id', $productId)
            ->where('variant_id', $variantId)
            ->where('status', StockReservation::STATUS_ACTIVE)
            ->select(DB::raw('SUM(quantity - released_quantity - consumed_quantity) as total'))
            ->value('total');

        return (string) BigDecimal::of((string) ($sum ?? '0'))->toScale(3, RoundingMode::HalfUp);
    }

    private function glInventoryBalance(Business $business): ?string
    {
        $account = AccountMappingResolver::accountFor($business, 'inventory');

        if ($account === null) {
            return null;
        }

        $sums = JournalEntryLine::query()
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_entry_lines.journal_entry_id')
            ->where('journal_entries.business_id', $business->getKey())
            ->where('journal_entry_lines.gl_account_id', $account->getKey())
            ->selectRaw('SUM(debit) as debit, SUM(credit) as credit')
            ->first();

        $debit = BigDecimal::of((string) ($sums->debit ?? '0'));
        $credit = BigDecimal::of((string) ($sums->credit ?? '0'));

        return (string) $debit->minus($credit)->toScale(4, RoundingMode::HalfUp);
    }

    /**
     * @return list<array{transfer_number: string, product_id: int, quantity: string}>
     */
    private function inTransit(int $businessId, ?int $warehouseId): array
    {
        $transfers = StockTransfer::query()
            ->where('business_id', $businessId)
            ->where('status', StockTransfer::STATUS_IN_TRANSIT)
            ->when($warehouseId !== null, fn ($query) => $query->where(function ($nested) use ($warehouseId): void {
                $nested->where('from_warehouse_id', $warehouseId)->orWhere('to_warehouse_id', $warehouseId);
            }))
            ->with('lines')
            ->get();

        $rows = [];

        foreach ($transfers as $transfer) {
            foreach ($transfer->lines as $line) {
                $gap = BigDecimal::of($line->quantity)
                    ->minus(BigDecimal::of($line->received_quantity))
                    ->minus(BigDecimal::of($line->damaged_quantity))
                    ->minus(BigDecimal::of($line->quarantined_quantity))
                    ->toScale(3, RoundingMode::HalfUp);

                if ($gap->isPositive()) {
                    $rows[] = [
                        'transfer_number' => $transfer->transfer_number,
                        'product_id' => (int) $line->product_id,
                        'quantity' => (string) $gap,
                    ];
                }
            }
        }

        return $rows;
    }

    /**
     * @return list<array{transfer_number: string, product_id: int, quantity: string}>
     */
    private function shortQuantities(int $businessId, ?int $warehouseId): array
    {
        $transfers = StockTransfer::query()
            ->where('business_id', $businessId)
            ->where('status', StockTransfer::STATUS_COMPLETED)
            ->where('in_transit', true)
            ->when($warehouseId !== null, fn ($query) => $query->where(function ($nested) use ($warehouseId): void {
                $nested->where('from_warehouse_id', $warehouseId)->orWhere('to_warehouse_id', $warehouseId);
            }))
            ->with('lines')
            ->get();

        $rows = [];

        foreach ($transfers as $transfer) {
            foreach ($transfer->lines as $line) {
                $short = BigDecimal::of($line->quantity)
                    ->minus(BigDecimal::of($line->received_quantity))
                    ->minus(BigDecimal::of($line->damaged_quantity))
                    ->minus(BigDecimal::of($line->quarantined_quantity))
                    ->toScale(3, RoundingMode::HalfUp);

                if ($short->isPositive()) {
                    $rows[] = [
                        'transfer_number' => $transfer->transfer_number,
                        'product_id' => (int) $line->product_id,
                        'quantity' => (string) $short,
                    ];
                }
            }
        }

        return $rows;
    }

    /**
     * @return list<array{warehouse_id: int, product_id: int, variant_id: int|null, provisional_quantity: string, provisional_cost: string}>
     */
    private function provisional(int $businessId, ?int $warehouseId): array
    {
        return StockBalance::query()
            ->where('business_id', $businessId)
            ->when($warehouseId !== null, fn ($query) => $query->where('warehouse_id', $warehouseId))
            ->where('provisional_quantity', '>', 0)
            ->get()
            ->map(fn (StockBalance $row): array => [
                'warehouse_id' => (int) $row->warehouse_id,
                'product_id' => (int) $row->product_id,
                'variant_id' => $row->variant_id !== null ? (int) $row->variant_id : null,
                'provisional_quantity' => (string) BigDecimal::of($row->provisional_quantity)->toScale(3, RoundingMode::HalfUp),
                'provisional_cost' => (string) BigDecimal::of($row->provisional_cost)->toScale(4, RoundingMode::HalfUp),
            ])
            ->all();
    }
}
