<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

/**
 * The product list orders by id inside one shop. Without an index
 * that carries id, SQLite sorts the whole catalogue on every page —
 * 1.9 s for the last page of a 300,000-product shop. (business_id, id)
 * turns that into an index scan (20 ms, measured).
 */
it('carries the business and id index on products', function (): void {
    $names = collect(DB::select("PRAGMA index_list('products')"))
        ->pluck('name')
        ->all();

    expect($names)->toContain('products_business_id_id_index');
});

it('answers the list ordering from the index', function (): void {
    $plan = collect(DB::select('EXPLAIN QUERY PLAN select * from products where business_id = 1 order by id limit 15 offset 100'))
        ->pluck('detail')
        ->implode(' | ');

    expect($plan)->toContain('products_business_id_id_index')
        ->and($plan)->not->toContain('TEMP B-TREE');
});
