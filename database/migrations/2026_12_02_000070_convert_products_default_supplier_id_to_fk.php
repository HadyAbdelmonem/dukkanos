<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// F5.2: `products.default_supplier_id` was
// a plain integer until parties (F3.5
// migration 000025). It becomes a real FK
// to `suppliers`. The old values were
// placeholder ints with no supplier rows
// behind them (suppliers did not exist), so
// the column is dropped and re-added —
// nothing real is lost.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->dropColumn('default_supplier_id');
        });
        Schema::table('products', function (Blueprint $table): void {
            $table->foreignId('default_supplier_id')->nullable()->constrained('suppliers')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->dropForeign(['default_supplier_id']);
            $table->dropColumn('default_supplier_id');
        });
        Schema::table('products', function (Blueprint $table): void {
            $table->unsignedBigInteger('default_supplier_id')->nullable();
        });
    }
};
