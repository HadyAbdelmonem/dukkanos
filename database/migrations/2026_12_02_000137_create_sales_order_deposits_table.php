<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// F8.8: the link between a sales order and
// one of its deposits. The deposit itself is
// an F5.6 payment (a receipt with no
// allocations — an unapplied customer
// advance); this row ties it to the order
// and tracks what happened to it. The amounts
// are the money trail: applied (settled
// against fulfillment invoices), refunded
// (cash back to the customer), forfeited
// (kept as other income). The original
// payment row is never edited or deleted, so
// the deposit stays traceable (E8.12).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_order_deposits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sales_order_id')->constrained('sales_orders')->cascadeOnDelete();
            $table->foreignId('payment_id')->constrained('payments')->restrictOnDelete();
            $table->string('status', 16)->default('active');
            $table->decimal('applied_amount', 18, 4)->default('0.0000');
            $table->decimal('refunded_amount', 18, 4)->default('0.0000');
            $table->decimal('forfeited_amount', 18, 4)->default('0.0000');
            $table->foreignId('refund_payment_id')->nullable()->constrained('payments')->nullOnDelete();
            $table->foreignId('forfeit_journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->timestamps();

            $table->index(['sales_order_id', 'status'], 'sales_order_deposits_order_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_order_deposits');
    }
};
