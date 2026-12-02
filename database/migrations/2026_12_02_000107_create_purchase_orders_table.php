<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// F7.2: the purchase order header. Draft →
// approved → partially_received → received
// → closed (cancelled is terminal from
// draft / approved). `pending_approval`
// is the F2.9 half of the lifecycle: an
// enabled `purchase_order` rule at or
// above its threshold holds the order
// pending until a different user approves
// it (maker-checker). `warehouse_id` is
// the warehouse the goods will land in
// (nullable at creation — the invoice
// needs it at conversion). The order has
// no stored total (computed on the fly)
// and no freight / discount / tax: those
// live on the invoice (F7.1).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_id')->nullable()->constrained()->nullOnDelete();
            $table->string('document_number', 32);
            $table->string('status', 24)->default('draft');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'document_number'], 'purchase_orders_number_unique');
            $table->index(['business_id', 'supplier_id'], 'purchase_orders_supplier_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_orders');
    }
};
