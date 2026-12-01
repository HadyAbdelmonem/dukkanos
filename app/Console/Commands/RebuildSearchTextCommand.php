<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Support\ProductSearchTextService;
use Illuminate\Console\Command;

/**
 * Backfill `search_text` for existing products (F3.4, ADR-009
 * migration note). Re-run safe: rebuilding overwrites the
 * column with the same value when nothing changed. Use
 * `--business=` to limit the backfill to one business.
 */
final class RebuildSearchTextCommand extends Command
{
    protected $signature = 'catalog:rebuild-search-text {--business= : Limit the backfill to one business id}';

    protected $description = 'Rebuild the normalised search_text of products (F3.4).';

    public function handle(ProductSearchTextService $service): int
    {
        $query = Product::query()->orderBy('id');

        $businessId = $this->option('business');
        if ($businessId !== null) {
            $query->where('business_id', (int) $businessId);
        }

        $count = 0;
        $query->chunkById(500, function ($products) use ($service, &$count): void {
            foreach ($products as $product) {
                $service->rebuild($product);
                $count++;
            }
        });

        $this->info("Rebuilt search_text for {$count} products.");

        return self::SUCCESS;
    }
}
