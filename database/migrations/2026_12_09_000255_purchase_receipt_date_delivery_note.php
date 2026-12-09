<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Purchasing Batch C: the receipt header the ERP references carry
// (ERPNext Purchase Receipt posting date / supplier delivery
// note, Odoo receipt source document). `receipt_date` is the
// user-entered date the goods physically arrived and
// `supplier_delivery_note_number` is the supplier's delivery
// note (إذن التسليم) reference — both nullable free header data.
// The system `received_at` timestamp is unchanged: posting still
// stamps it, and no stock or accounting posting reads the new
// columns.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_receipts', function (Blueprint $table) {
            $table->date('receipt_date')->nullable()->after('received_at');
            $table->string('supplier_delivery_note_number', 64)->nullable()->after('receipt_date');
        });
    }

    public function down(): void
    {
        Schema::table('purchase_receipts', function (Blueprint $table) {
            $table->dropColumn(['receipt_date', 'supplier_delivery_note_number']);
        });
    }
};
