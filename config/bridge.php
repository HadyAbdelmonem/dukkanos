<?php

declare(strict_types=1);

/*
 * Shop bridge (website <-> DukkanOS). DukkanOS is the source of truth for
 * stock and prices; the website follows it. Everything here is new and
 * additive: no existing module behaviour depends on these values.
 */
return [
    'key' => env('BRIDGE_KEY', ''),
    'shop_url' => env('SHOP_BRIDGE_URL', ''),
    'shop_key' => env('SHOP_BRIDGE_KEY', ''),
    'shop_enabled' => (bool) env('SHOP_BRIDGE_ENABLED', false),
    'shop_push' => (bool) env('SHOP_BRIDGE_PUSH', false),
    'timeout' => (int) env('SHOP_BRIDGE_TIMEOUT', 8),
    'business_id' => env('BRIDGE_BUSINESS_ID'),
    'warehouse_id' => env('BRIDGE_WAREHOUSE_ID'),
    'price_list_id' => env('BRIDGE_PRICE_LIST_ID'),
    // One key per shop, as JSON: {"1":"key-for-shop-1","2":"key-for-shop-2"}.
    // BRIDGE_KEY above stays the key for BRIDGE_BUSINESS_ID, so the shop that
    // is live today keeps working without a change.
    'tenants_json' => env('BRIDGE_TENANTS', '[]'),
];
