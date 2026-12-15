<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Support\CatalogSearchService;
use App\Shared\Arabic\ArabicNormalizer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Search benchmark (F3.4, E3.8, ADR-009). Seeds a realistic
 * catalogue of N products (default 50,000) in a dedicated
 * benchmark business, then measures the search query classes
 * (exact barcode, exact SKU, 1-token, 2-token, numeric token)
 * and reports p50/p95/max. Refuses to run in production.
 * Numbers on sqlite are indicative only — the MySQL 8.4
 * measurement must be re-run on the live VPS before the
 * Alpha gate.
 */
final class BenchmarkSearchCommand extends Command
{
    protected $signature = 'catalog:benchmark-search {--products=50000 : Number of products to seed}';

    protected $description = 'Benchmark catalogue search on N realistic products (F3.4, E3.8).';

    public function handle(CatalogSearchService $search): int
    {
        if (app()->environment('production')) {
            $this->error('Refusing to run the search benchmark in production.');

            return self::FAILURE;
        }

        $count = (int) $this->option('products');

        $business = Business::query()->firstOrCreate(
            ['name' => 'Search benchmark'],
            ['activity_preset' => 'electrical', 'base_currency' => 'EGP', 'timezone' => 'Africa/Cairo', 'status' => Business::STATUS_ACTIVE],
        );

        Product::query()->where('business_id', $business->getKey())->delete();

        $category = Category::query()->firstOrCreate(
            ['business_id' => $business->getKey(), 'name_ar' => 'تأسيس كهرباء'],
            ['name_en' => 'Electrical installation', 'status' => 'active'],
        );

        $names = [
            'كابل كهرباء نحاس', 'لمبة LED موفرة', 'قاطع أمبير', 'فيشة كهرباء',
            'مفتاح إنارة', 'سلك نحاس معزول', 'بريزة جدارية', 'وصلة تمديد',
            'كشاف طوارئ', 'مروحة سقف', 'سخان كهربائي', 'عداد كهرباء',
        ];

        $now = now()->toDateTimeString();
        $this->info("Seeding {$count} products…");

        for ($offset = 0; $offset < $count; $offset += 1000) {
            $rows = [];
            $batch = min(1000, $count - $offset);
            for ($i = 0; $i < $batch; $i++) {
                $n = $offset + $i;
                $name = $names[$n % count($names)].' '.($n % 100 + 1).' أمبير';
                $sku = 'BENCH-'.$n;
                $barcode = '622'.str_pad((string) ($n % 1000000000), 10, '0', STR_PAD_LEFT);
                $tokens = ArabicNormalizer::tokens($name.' '.$sku.' '.$barcode);
                $rows[] = [
                    'business_id' => $business->getKey(),
                    'category_id' => $category->getKey(),
                    'name_ar' => $name,
                    'sku' => $sku,
                    'barcode' => $barcode,
                    'product_type' => 'stock',
                    'status' => 'active',
                    'minimum_stock' => 0,
                    'reorder_quantity' => 0,
                    'search_text' => implode(' ', array_values(array_unique($tokens))),
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
            DB::table('products')->insert($rows);
        }

        $this->info('Running the query set…');

        $queries = [
            'exact barcode' => '6220000000123',
            'exact SKU' => 'BENCH-12345',
            '1-token' => 'لمبه',
            '2-token' => 'قاطع 32',
            'numeric token' => '2.5',
        ];

        foreach ($queries as $label => $query) {
            $durations = [];
            for ($i = 0; $i < 20; $i++) {
                $start = hrtime(true);
                $search->search($business, $query, 15);
                $durations[] = (hrtime(true) - $start) / 1_000_000;
            }
            sort($durations);
            $p50 = $durations[(int) floor(count($durations) * 0.5)];
            $p95 = $durations[(int) floor(count($durations) * 0.95)];
            $max = max($durations);
            $this->line(sprintf(
                '%-14s p50 %7.1f ms  p95 %7.1f ms  max %7.1f ms',
                $label, $p50, $p95, $max,
            ));
        }

        $this->info('Done. Benchmark business id '.$business->getKey().'.');

        return self::SUCCESS;
    }
}
