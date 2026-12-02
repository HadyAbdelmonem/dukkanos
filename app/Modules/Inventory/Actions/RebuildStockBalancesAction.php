<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Services\StockReconciliationService;
use App\Shared\Audit\AuditLogger;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;

/**
 * Rebuilds the balance table from the
 * ledger (F6.10, E6.11): for each key,
 * `on_hand` = the ledger sum and
 * `reserved` = the sum of outstanding
 * reservation holds. The balance table
 * is a PROJECTION — rebuilding it is
 * legitimate and touches NO movement
 * and NO journal. `average_cost` is
 * left untouched (a cost attribute,
 * not derivable from a simple sum). A
 * missing balance row is created with
 * the ledger quantity and a zero
 * average cost — the report flags it,
 * and the cost needs an explicit cost
 * adjustment (F6.7).
 *
 * The audit record (`stock.balances_rebuilt`,
 * with the before/after per key) IS
 * the rebuild evidence E6.11 requires.
 *
 * @return array{rebuilt: int, changed: int}
 */
final class RebuildStockBalancesAction extends Action
{
    protected function handle(mixed ...$args): mixed
    {
        /** @var Business $business */
        /** @var User $actor */
        [$business, $actor] = $args;

        return DB::transaction(function () use ($business, $actor): array {
            $businessId = (int) $business->getKey();

            $report = app(StockReconciliationService::class)->reconcile($business);

            $changed = [];

            foreach ($report['keys'] as $key) {
                $balance = StockBalance::query()
                    ->where('business_id', $businessId)
                    ->where('warehouse_id', $key['warehouse_id'])
                    ->where('product_id', $key['product_id'])
                    ->where('variant_key', $key['variant_id'] ?? 0)
                    ->lockForUpdate()
                    ->first();

                $onHand = BigDecimal::of($key['ledger_quantity'])->toScale(3, RoundingMode::HalfUp);
                $reserved = BigDecimal::of($key['reserved_calculated'])->toScale(3, RoundingMode::HalfUp);

                if ($balance === null) {
                    StockBalance::create([
                        'business_id' => $businessId,
                        'warehouse_id' => $key['warehouse_id'],
                        'product_id' => $key['product_id'],
                        'variant_id' => $key['variant_id'],
                        'variant_key' => $key['variant_id'] ?? 0,
                        'on_hand' => (string) $onHand,
                        'reserved' => (string) $reserved,
                        'average_cost' => '0.0000',
                        'provisional_quantity' => '0.000',
                        'provisional_cost' => '0.0000',
                    ]);

                    $changed[] = [
                        'warehouse_id' => $key['warehouse_id'],
                        'product_id' => $key['product_id'],
                        'variant_id' => $key['variant_id'],
                        'before' => null,
                        'after' => (string) $onHand,
                    ];

                    continue;
                }

                $beforeOnHand = BigDecimal::of($balance->on_hand)->toScale(3, RoundingMode::HalfUp);
                $beforeReserved = BigDecimal::of($balance->reserved ?? '0.000')->toScale(3, RoundingMode::HalfUp);

                if ((string) $beforeOnHand === (string) $onHand && (string) $beforeReserved === (string) $reserved) {
                    continue;
                }

                $balance->update([
                    'on_hand' => (string) $onHand,
                    'reserved' => (string) $reserved,
                ]);

                $changed[] = [
                    'warehouse_id' => $key['warehouse_id'],
                    'product_id' => $key['product_id'],
                    'variant_id' => $key['variant_id'],
                    'before' => (string) $beforeOnHand,
                    'after' => (string) $onHand,
                ];
            }

            AuditLogger::record('stock.balances_rebuilt', null, [
                'changed_keys' => $changed,
            ], $actor, $businessId);

            return [
                'rebuilt' => count($report['keys']),
                'changed' => count($changed),
            ];
        });
    }
}
