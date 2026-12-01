<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * F3.5: align the table with the ERD (SUPPLIER_PRODUCT_CODES
     * has `supplier_code` + `supplier_name`; F3.4 created `code`
     * only). `renameColumn` is native in Laravel 11+ (sqlite +
     * MySQL 8.4). The old index names keep the `code` text —
     * cosmetic only. Re-run safe: rename + add column, no data
     * loss.
     */
    public function up(): void
    {
        Schema::table('supplier_product_codes', function (Blueprint $table): void {
            $table->renameColumn('code', 'supplier_code');
            $table->string('supplier_name')->nullable()->after('supplier_code');
        });
    }

    public function down(): void
    {
        Schema::table('supplier_product_codes', function (Blueprint $table): void {
            $table->renameColumn('supplier_code', 'code');
            $table->dropColumn('supplier_name');
        });
    }
};
