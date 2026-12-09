<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Purchase-invoice parity with the sales invoice: a line discount
// may be entered as a percent or a fixed amount, and the invoice
// discount keeps the entered type/value so an edit re-opens with
// the same choice. `discount_amount` stays the computed money
// value everywhere (calculator, posting, journals unchanged);
// existing lines were amount-entered, hence the 'amount' default.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_invoice_lines', function (Blueprint $table) {
            $table->string('discount_type', 20)->default('amount')->after('discount_amount');
            $table->decimal('discount_percent', 5, 2)->default(0)->after('discount_type');
        });

        Schema::table('purchase_invoices', function (Blueprint $table) {
            $table->string('discount_type', 20)->nullable()->after('discount_amount');
            $table->decimal('discount_value', 18, 4)->nullable()->after('discount_type');
            // The supplier's own bill reference (ERPNext Supplier
            // Invoice No / Odoo Bill Reference): matching and
            // duplicate-entry prevention per supplier.
            $table->string('supplier_invoice_number', 64)->nullable()->after('discount_value');
            $table->date('supplier_invoice_date')->nullable()->after('supplier_invoice_number');
            $table->date('due_date')->nullable()->after('supplier_invoice_date');
            $table->index(['business_id', 'supplier_id', 'supplier_invoice_number'], 'purchase_invoices_supplier_number_idx');
        });
    }

    public function down(): void
    {
        Schema::table('purchase_invoice_lines', function (Blueprint $table) {
            $table->dropColumn(['discount_type', 'discount_percent']);
        });

        Schema::table('purchase_invoices', function (Blueprint $table) {
            $table->dropIndex('purchase_invoices_supplier_number_idx');
            $table->dropColumn(['discount_type', 'discount_value', 'supplier_invoice_number', 'supplier_invoice_date', 'due_date']);
        });
    }
};
