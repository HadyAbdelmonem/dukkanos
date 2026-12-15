<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// F7.2: `purchase_invoices.purchase_order_id`
// was a plain integer until orders existed
// (F7.1 migration 000103). It becomes a
// real FK to `purchase_orders`. No invoice
// can reference an order yet (orders did
// not exist before this deploy), so the
// column is dropped and re-added —
// nothing real is lost (the F3.5 → F5.2
// supplier_id precedent).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_invoices', function (Blueprint $table): void {
            $table->dropColumn('purchase_order_id');
        });
        Schema::table('purchase_invoices', function (Blueprint $table): void {
            $table->foreignId('purchase_order_id')->nullable()->constrained('purchase_orders')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('purchase_invoices', function (Blueprint $table): void {
            $table->dropForeign(['purchase_order_id']);
            $table->dropColumn('purchase_order_id');
        });
        Schema::table('purchase_invoices', function (Blueprint $table): void {
            $table->unsignedBigInteger('purchase_order_id')->nullable();
        });
    }
};
