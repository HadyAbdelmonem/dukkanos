<?php

declare(strict_types=1);

namespace App\Modules\Bridge\Services;

use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductPrice;
use App\Modules\Inventory\Models\StockBalance;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Pushes stock and price changes to the website as they happen (InfinityFree
 * has no cron, so the website cannot poll). Best effort: a failed push is
 * logged and never breaks the DukkanOS operation that triggered it.
 */
final class ShopNotifier
{
    public function stock(StockBalance $balance): void
    {
        $product = Product::query()
            ->where('business_id', (int) $balance->business_id)
            ->find($balance->product_id);
        if ($product === null) {
            return;
        }

        $available = (float) $balance->on_hand - (float) ($balance->reserved ?? 0);

        // The row's own business decides whose queue this lands in: with one
        // DukkanOS serving many shops, a change never crosses shops.
        $this->push([[
            'sku' => (string) $product->sku,
            'quantity' => number_format(max(0.0, $available), 3, '.', ''),
        ]], (int) $balance->business_id);
    }

    public function price(ProductPrice $price): void
    {
        $defaultListId = (int) config('bridge.price_list_id', 0);
        if ($defaultListId !== 0 && (int) $price->price_list_id !== $defaultListId) {
            return;
        }
        if ($price->variant_id !== null) {
            return;
        }

        $product = Product::query()
            ->where('business_id', (int) $price->business_id)
            ->find($price->product_id);
        if ($product === null) {
            return;
        }

        $this->push([[
            'sku' => (string) $product->sku,
            'price' => number_format((float) $price->price, 2, '.', ''),
        ]], (int) $price->business_id);
    }

    /**
     * Queue the change for the website. The site drains this on its next
     * request: InfinityFree closes the connection on requests that come from
     * a datacenter host, so a direct push from here never arrives.
     *
     * @param  array<int, array<string, string>>  $items
     */
    public function enqueue(array $items, ?int $businessId = null): void
    {
        $businessId = $businessId ?? (int) config('bridge.business_id', 0);
        if ($businessId === 0) {
            return;
        }

        foreach ($items as $item) {
            if (! isset($item['sku']) || $item['sku'] === '') {
                continue;
            }

            DB::table('bridge_outbox')->insert([
                'business_id' => $businessId,
                'sku' => (string) $item['sku'],
                'quantity' => $item['quantity'] ?? null,
                'price' => $item['price'] ?? null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    /** @param  array<int, array<string, string>>  $items */
    public function push(array $items, ?int $businessId = null): void
    {
        $this->enqueue($items, $businessId);

        // The queue is the delivery path. A direct push only makes sense on a
        // host that accepts it, so it stays off unless explicitly enabled.
        if (! config('bridge.shop_push') || (string) config('bridge.shop_url') === '') {
            return;
        }

        $url = rtrim((string) config('bridge.shop_url'), '/').'/api/bridge/stock';

        try {
            $response = Http::withHeaders([
                'X-Bridge-Key' => (string) config('bridge.shop_key'),
                'Accept' => 'application/json',
            ])->timeout((int) config('bridge.timeout', 8))->post($url, ['items' => $items]);

            if (! $response->successful()) {
                Log::warning('shop bridge: push rejected', ['status' => $response->status(), 'items' => $items]);
            }
        } catch (Throwable $e) {
            Log::warning('shop bridge: push failed', ['error' => $e->getMessage(), 'items' => $items]);
        }
    }
}
