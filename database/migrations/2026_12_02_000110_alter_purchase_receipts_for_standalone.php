<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// F7.3: a receipt can stand alone against
// an order (goods in, invoice later), so
// `purchase_invoice_id` becomes nullable
// and the receipt gains `purchase_order_id`
// + `notes`. The column is dropped and
// re-added (the F5.2 precedent) — no
// production data exists yet, and every
// receipt so far has an invoice behind it.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_receipts', function (Blueprint $table): void {
            $table->dropForeign(['purchase_invoice_id']);
            $table->dropColumn('purchase_invoice_id');
        });
        Schema::table('purchase_receipts', function (Blueprint $table): void {
            $table->foreignId('purchase_invoice_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('purchase_order_id')->nullable()->constrained()->nullOnDelete();
            $table->text('notes')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('purchase_receipts', function (Blueprint $table): void {
            $table->dropForeign(['purchase_invoice_id']);
            $table->dropForeign(['purchase_order_id']);
            $table->dropColumn('purchase_invoice_id');
            $table->dropColumn('purchase_order_id');
            $table->dropColumn('notes');
        });
        Schema::table('purchase_receipts', function (Blueprint $table): void {
            $table->foreignId('purchase_invoice_id')->constrained()->cascadeOnDelete();
        });
    }
};
