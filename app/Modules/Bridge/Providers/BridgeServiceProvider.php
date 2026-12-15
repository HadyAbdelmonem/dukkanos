<?php

declare(strict_types=1);

namespace App\Modules\Bridge\Providers;

use App\Modules\Bridge\Services\ShopNotifier;
use App\Modules\Catalog\Models\ProductPrice;
use App\Modules\Inventory\Models\StockBalance;
use Illuminate\Support\ServiceProvider;

/**
 * Push-based sync: DukkanOS tells the website about a stock or price change
 * as it happens. Registered additively — no Sales, Inventory or Catalog file
 * is modified; the listeners only observe models those modules already write.
 */
final class BridgeServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if (! config('bridge.shop_enabled')) {
            return;
        }

        StockBalance::updated(function (StockBalance $balance): void {
            app(ShopNotifier::class)->stock($balance);
        });

        ProductPrice::updated(function (ProductPrice $price): void {
            app(ShopNotifier::class)->price($price);
        });

        ProductPrice::created(function (ProductPrice $price): void {
            app(ShopNotifier::class)->price($price);
        });
    }
}
