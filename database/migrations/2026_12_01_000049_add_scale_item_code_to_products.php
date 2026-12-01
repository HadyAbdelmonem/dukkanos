<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// The item code a scale prints for this product
// (F3.10): the 5-digit code embedded in a scale
// barcode. Unique per business; null when the product
// is never sold by weight/price barcode.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->string('scale_item_code', 20)->nullable()->after('tax_class');
            $table->unique(['business_id', 'scale_item_code']);
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->dropUnique(['business_id', 'scale_item_code']);
            $table->dropColumn('scale_item_code');
        });
    }
};
