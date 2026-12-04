<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// F8.2: the receipt's tendered cash and
// change due belong on the invoice — the
// receipt preview on the show page reads
// them, and they are the audit trail for
// what the customer handed over. Set at
// checkout; null tendered means the sale
// was not paid in cash.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_invoices', function (Blueprint $table) {
            $table->decimal('cash_tendered', 18, 4)->nullable()->after('total_amount');
            $table->decimal('change_due', 18, 4)->default(0)->after('cash_tendered');
        });
    }

    public function down(): void
    {
        Schema::table('sales_invoices', function (Blueprint $table) {
            $table->dropColumn(['cash_tendered', 'change_due']);
        });
    }
};
