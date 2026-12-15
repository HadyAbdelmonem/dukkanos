<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Catalog list ordering (load test, Dec 2026).
 *
 * The product list is `where business_id = ? order by id`. The only
 * index the table had was (business_id, status), which does not carry
 * `id`, so SQLite sorted every product of the shop into a temp b-tree
 * on each page request. Measured on a 300,000-product shop: last page
 * 1,896 ms, deep page 508 ms.
 *
 * (business_id, id) answers the same query as an index scan and seeks
 * straight to the offset: the same pages measured 20 ms and 11 ms
 * (92x and 45x). Nothing else changes — it is a plain index, no data
 * moves, and the query text stays as it is.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->index(['business_id', 'id'], 'products_business_id_id_index');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->dropIndex('products_business_id_id_index');
        });
    }
};
