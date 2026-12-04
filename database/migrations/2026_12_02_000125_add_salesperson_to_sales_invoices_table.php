<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// F8.3: the salesperson of a sale. A
// nullable FK to users — the commercial
// owner of the sale, which may differ from
// the cashier who typed it (created_by
// stays the audit actor). The index name
// is short on purpose (MySQL 64-char
// limit — the F4.1 lesson).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_invoices', function (Blueprint $table) {
            $table->foreignId('salesperson_id')->nullable()->after('created_by')->constrained('users')->nullOnDelete();
            $table->index(['business_id', 'salesperson_id'], 'sales_inv_salesperson_idx');
        });
    }

    public function down(): void
    {
        Schema::table('sales_invoices', function (Blueprint $table) {
            $table->dropIndex('sales_inv_salesperson_idx');
            $table->dropForeign(['salesperson_id']);
            $table->dropColumn('salesperson_id');
        });
    }
};
