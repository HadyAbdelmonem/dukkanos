<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// F8.9: a sales return (مرتجع مبيعات). Linked
// to a posted sales invoice by default; a
// no-invoice return needs the business
// setting `sales_return_policy = allow_unlinked`
// (plus a reason and the sales.return_unlinked
// permission). The disposition decides where
// the goods physically go — restock returns
// them to the warehouse, quarantine moves
// them to the quarantine warehouse, damaged
// discards them (no movement, no COGS
// reversal). The settlement decides what the
// customer gets: credit (the receivable falls
// and may go negative — that negative balance
// IS the credit), refund (cash out from an
// explicit account), or offset (the credit
// applies to another posted invoice of the
// same customer). An exchange links the
// return to the new sale it spawns.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_returns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('sales_invoice_id')->nullable()->constrained('sales_invoices')->nullOnDelete();
            $table->foreignId('customer_id')->constrained('customers')->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained('warehouses')->restrictOnDelete();
            $table->foreignId('quarantine_warehouse_id')->nullable()->constrained('warehouses')->nullOnDelete();
            $table->foreignId('applied_to_invoice_id')->nullable()->constrained('sales_invoices')->nullOnDelete();
            $table->foreignId('refund_payment_id')->nullable()->constrained('payments')->nullOnDelete();
            $table->foreignId('exchange_invoice_id')->nullable()->constrained('sales_invoices')->nullOnDelete();
            $table->string('document_number', 32);
            $table->string('status', 16)->default('draft');
            $table->string('return_type', 16);
            $table->string('disposition', 16);
            $table->string('settlement', 16)->default('credit');
            $table->text('reason')->nullable();
            $table->decimal('total_amount', 18, 4)->default('0.0000');
            $table->decimal('applied_amount', 18, 4)->default('0.0000');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['business_id', 'branch_id', 'document_number'], 'sales_returns_number_unique');
            $table->index(['business_id', 'customer_id', 'status'], 'sales_returns_customer_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_returns');
    }
};
