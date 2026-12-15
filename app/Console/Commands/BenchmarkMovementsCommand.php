<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Modules\Business\Models\Branch;
use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\Unit;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Warehouse;
use App\Shared\Observability\SlowQueryRecorder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Movements benchmark (F12.13, E12.24). Seeds a realistic ledger
 * of N stock movements (default 1,000,000) for one product in a
 * dedicated benchmark business, then measures the hot query
 * classes (ledger balance, paginated movements list, source
 * lookup) and reports p50/p95/max. Refuses to run in production.
 * Numbers on sqlite are indicative only — the MySQL 8.4
 * measurement must be re-run on the live VPS before the Alpha
 * gate. No latency target is asserted anywhere (the roadmap
 * specifies none).
 */
final class BenchmarkMovementsCommand extends Command
{
    protected $signature = 'inventory:benchmark-movements {--movements=1000000 : Number of movements to seed}';

    protected $description = 'Benchmark stock-movement queries on N realistic movements (F12.13, E12.24).';

    public function handle(SlowQueryRecorder $slowQueries): int
    {
        if (app()->environment('production')) {
            $this->error('Refusing to run the movements benchmark in production.');

            return self::FAILURE;
        }

        $count = (int) $this->option('movements');

        $business = Business::query()->firstOrCreate(
            ['name' => 'Movements benchmark'],
            ['activity_preset' => 'electrical', 'base_currency' => 'EGP', 'timezone' => 'Africa/Cairo', 'status' => Business::STATUS_ACTIVE],
        );

        StockMovement::query()->where('business_id', $business->getKey())->delete();

        $branch = Branch::query()->firstOrCreate(
            ['business_id' => $business->getKey(), 'name_ar' => 'الفرع الرئيسي'],
            ['name_en' => 'Main branch', 'status' => 'active'],
        );

        $warehouse = Warehouse::query()->firstOrCreate(
            ['business_id' => $business->getKey(), 'branch_id' => $branch->getKey(), 'name' => 'Benchmark warehouse'],
            ['warehouse_type' => 'sellable', 'status' => 'active'],
        );

        $category = Category::query()->firstOrCreate(
            ['business_id' => $business->getKey(), 'name_ar' => 'تأسيس كهرباء'],
            ['name_en' => 'Electrical installation', 'status' => 'active'],
        );

        $unit = Unit::query()->firstOrCreate(
            ['business_id' => $business->getKey(), 'name_ar' => 'قطعة'],
            ['symbol' => 'pc', 'precision' => 0],
        );

        $product = Product::query()->firstOrCreate(
            ['business_id' => $business->getKey(), 'sku' => 'BENCH-MOV-1'],
            [
                'category_id' => $category->getKey(),
                'name_ar' => 'كابل كهرباء نحاس',
                'barcode' => '6220000000001',
                'product_type' => 'stock',
                'status' => 'active',
                'minimum_stock' => 0,
                'reorder_quantity' => 0,
                'search_text' => 'كابل كهرباء نحاس BENCH-MOV-1 6220000000001',
            ],
        );

        $now = now()->toDateTimeString();
        $this->info("Seeding {$count} movements…");

        for ($offset = 0; $offset < $count; $offset += 1000) {
            $rows = [];
            $batch = min(1000, $count - $offset);

            for ($i = 0; $i < $batch; $i++) {
                $n = $offset + $i;
                $inflow = $n % 2 === 0;

                $rows[] = [
                    'business_id' => $business->getKey(),
                    'warehouse_id' => $warehouse->getKey(),
                    'product_id' => $product->getKey(),
                    'variant_id' => null,
                    'cable_roll_id' => null,
                    'movement_type' => $inflow ? StockMovement::TYPE_PURCHASE_RECEIPT : StockMovement::TYPE_SALE_ISSUE,
                    'source_type' => $inflow ? 'purchase_receipt' : 'sales_invoice',
                    'source_id' => $n + 1,
                    'source_number' => ($inflow ? 'PUR-' : 'INV-').str_pad((string) ($n + 1), 7, '0', STR_PAD_LEFT),
                    'unit_id' => $unit->getKey(),
                    'unit_quantity' => $inflow ? '10.000' : '4.000',
                    'conversion_factor_snapshot' => '1.00000000',
                    'base_quantity' => $inflow ? '10.000' : '-4.000',
                    'unit_cost' => '6.0000',
                    'reversal_id' => null,
                    'created_by' => null,
                    'created_at' => $now,
                ];
            }

            DB::table('stock_movements')->insert($rows);
        }

        $this->info('Running the query set…');
        $slowQueries->reset();

        $businessId = (int) $business->getKey();
        $warehouseId = (int) $warehouse->getKey();
        $productId = (int) $product->getKey();

        $this->measure('ledger balance', function () use ($businessId, $warehouseId, $productId): void {
            StockMovement::ledgerBalance($businessId, $warehouseId, $productId, null);
        });

        $this->measure('movements list', function () use ($businessId, $warehouseId, $productId): void {
            StockMovement::query()
                ->where('business_id', $businessId)
                ->where('warehouse_id', $warehouseId)
                ->where('product_id', $productId)
                ->orderBy('id', 'desc')
                ->limit(50)
                ->get();
        });

        $this->measure('source lookup', function () use ($businessId): void {
            StockMovement::query()
                ->where('business_id', $businessId)
                ->where('source_type', 'purchase_receipt')
                ->where('source_id', 500001)
                ->get();
        });

        $this->line(sprintf('slow queries observed: %d', $slowQueries->count()));
        $this->info('Done. Benchmark business id '.$business->getKey().'.');

        return self::SUCCESS;
    }

    /** Runs the query 20 times and reports p50/p95/max (no target asserted). */
    private function measure(string $label, callable $query): void
    {
        $durations = [];

        for ($i = 0; $i < 20; $i++) {
            $start = hrtime(true);
            $query();
            $durations[] = (hrtime(true) - $start) / 1_000_000;
        }

        sort($durations);
        $p50 = $durations[(int) floor(count($durations) * 0.5)];
        $p95 = $durations[(int) floor(count($durations) * 0.95)];
        $max = max($durations);

        $this->line(sprintf(
            '%-16s p50 %7.1f ms  p95 %7.1f ms  max %7.1f ms',
            $label, $p50, $p95, $max,
        ));
    }
}
