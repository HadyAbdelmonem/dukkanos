<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * CI #49 (MySQL 8.4): purchase_invoices.status was varchar(16) but
 * PurchaseInvoice::STATUS_CANCELLED_BY_REVERSAL is
 * 'cancelled_by_reversal' (21 chars), so cancelling a posted
 * purchase invoice failed with error 1406 (data too long) on
 * MySQL while SQLite silently accepted it. Widen to 32, matching
 * the other document status columns that carry long values.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_invoices', function (Blueprint $table): void {
            $table->string('status', 32)->default('draft')->change();
        });
    }

    public function down(): void
    {
        Schema::table('purchase_invoices', function (Blueprint $table): void {
            $table->string('status', 16)->default('draft')->change();
        });
    }
};
