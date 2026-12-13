<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Services;

use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Business\Models\Business;
use App\Modules\Inventory\Models\StockMovement;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * The item card (كارت الصنف, F6.11,
 * E6.12): one product's movement
 * history with the running balance
 * and the valuation after each
 * movement.
 *
 * The running balance is accumulated
 * over the FULL history, then the
 * filters are applied for display —
 * a date filter must NOT restart the
 * running balance at zero.
 *
 * The valuation per row is replayed
 * with the F6.7 engine's own math:
 * a receipt recomputes the average
 * with CostingService::weightedAverage;
 * an issue leaves it unchanged.
 */
final class ItemCardService
{
    /**
     * $warehouseIds, when given, is the caller's viewable-warehouse
     * scope: rows AND the final balance/valuation are restricted to
     * it (an empty list matches nothing). Null keeps the legacy
     * unrestricted behaviour for internal callers; a lone
     * $warehouseId also scopes the final totals to that warehouse.
     *
     * @param  list<int>|null  $warehouseIds
     * @return array{
     *   rows: list<array{movement_id: int, source_number: string|null, created_at: string, warehouse: string, warehouse_id: int, movement_type: string, quantity_in: string|null, quantity_out: string|null, running_balance: string, unit_cost: string, valuation: string, created_by: string|null, source_url: string|null, journal_entry_id: int|null}>,
     *   final_balance: string,
     *   final_valuation: string
     * }
     */
    public function card(
        Business $business,
        int $productId,
        ?int $warehouseId = null,
        ?string $from = null,
        ?string $to = null,
        ?string $movementType = null,
        ?array $warehouseIds = null,
    ): array {
        $businessId = (int) $business->getKey();
        $scopeIds = $warehouseIds ?? ($warehouseId !== null ? [$warehouseId] : null);

        $movements = StockMovement::query()
            ->where('business_id', $businessId)
            ->where('product_id', $productId)
            ->when($scopeIds !== null, fn ($query) => $query->whereIn('warehouse_id', $scopeIds))
            ->with(['warehouse', 'creator'])
            ->orderBy('id')
            ->get();

        $rows = [];

        // The running balance is per KEY
        // (warehouse + variant) — the
        // ledger is per key, so a product
        // held in two warehouses must not
        // mix their balances.
        $states = [];

        foreach ($movements as $movement) {
            $key = $movement->warehouse_id.':'.($movement->variant_id ?? 0);
            $state = $states[$key] ?? ['onHand' => BigDecimal::zero(), 'average' => BigDecimal::zero()];

            $quantity = BigDecimal::of($movement->base_quantity);
            $onHand = $state['onHand']->plus($quantity);
            $average = $state['average'];

            if ($quantity->isPositive()) {
                $average = BigDecimal::of(CostingService::weightedAverage(
                    (string) $state['onHand']->toScale(3, RoundingMode::HalfUp),
                    (string) $average->toScale(4, RoundingMode::HalfUp),
                    (string) $quantity->toScale(3, RoundingMode::HalfUp),
                    $movement->unit_cost,
                ));
            }

            $states[$key] = ['onHand' => $onHand, 'average' => $average];

            $valuation = $onHand->multipliedBy($average)->toScale(4, RoundingMode::HalfUp);

            $rows[] = [
                'movement_id' => (int) $movement->getKey(),
                'source_number' => $movement->source_number,
                'created_at' => (string) $movement->created_at,
                'warehouse' => $movement->warehouse !== null ? $movement->warehouse->name : '',
                'warehouse_id' => (int) $movement->warehouse_id,
                'movement_type' => $movement->movement_type,
                'quantity_in' => $quantity->isPositive() ? (string) $quantity->toScale(3, RoundingMode::HalfUp) : null,
                'quantity_out' => $quantity->isNegative() ? (string) $quantity->abs()->toScale(3, RoundingMode::HalfUp) : null,
                'running_balance' => (string) $onHand->toScale(3, RoundingMode::HalfUp),
                'unit_cost' => (string) BigDecimal::of($movement->unit_cost)->toScale(4, RoundingMode::HalfUp),
                'valuation' => (string) $valuation,
                'created_by' => $movement->creator?->name,
                'source_url' => $this->sourceUrl($businessId, $movement),
                'journal_entry_id' => $this->journalEntryId($businessId, $movement),
            ];
        }

        $filtered = array_values(array_filter($rows, function (array $row) use ($warehouseId, $from, $to, $movementType): bool {
            if ($warehouseId !== null && $row['warehouse_id'] !== $warehouseId) {
                return false;
            }

            if ($movementType !== null && $row['movement_type'] !== $movementType) {
                return false;
            }

            if ($from !== null && substr($row['created_at'], 0, 10) < $from) {
                return false;
            }

            if ($to !== null && substr($row['created_at'], 0, 10) > $to) {
                return false;
            }

            return true;
        }));

        // The product's totals are the sum
        // over its keys.
        $finalBalance = BigDecimal::zero();
        $finalValuation = BigDecimal::zero();

        foreach ($states as $state) {
            $finalBalance = $finalBalance->plus($state['onHand']);
            $finalValuation = $finalValuation->plus($state['onHand']->multipliedBy($state['average']));
        }

        return [
            'rows' => $filtered,
            'final_balance' => (string) $finalBalance->toScale(3, RoundingMode::HalfUp),
            'final_valuation' => (string) $finalValuation->toScale(4, RoundingMode::HalfUp),
        ];
    }

    private function journalEntryId(int $businessId, StockMovement $movement): ?int
    {
        $entry = JournalEntry::query()
            ->where('business_id', $businessId)
            ->where('source_type', $movement->source_type)
            ->where('source_id', $movement->source_id)
            ->first();

        if ($entry !== null) {
            return (int) $entry->getKey();
        }

        $correction = JournalEntry::query()
            ->where('business_id', $businessId)
            ->where('source_type', 'cost_correction')
            ->where('source_id', $movement->getKey())
            ->first();

        return $correction !== null ? (int) $correction->getKey() : null;
    }

    private function sourceUrl(int $businessId, StockMovement $movement): ?string
    {
        return match ($movement->source_type) {
            'stock_transfer' => "/businesses/{$businessId}/inventory/transfers/{$movement->source_id}",
            'stock_count' => "/businesses/{$businessId}/inventory/counts/{$movement->source_id}",
            'stock_adjustment' => "/businesses/{$businessId}/inventory/adjustments",
            'opening_stock' => $this->journalUrl($businessId, $movement),
            default => null,
        };
    }

    private function journalUrl(int $businessId, StockMovement $movement): ?string
    {
        $id = $this->journalEntryId($businessId, $movement);

        return $id !== null ? "/businesses/{$businessId}/accounting/journals/{$id}" : null;
    }
}
