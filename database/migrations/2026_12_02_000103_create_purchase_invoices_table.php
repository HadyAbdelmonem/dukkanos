<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// F7.1: the purchase invoice header. Draft →
// posted; posting creates the stock receipt,
// the supplier payable and the balanced
// journal in one transaction. `discount_amount`
// is the invoice-level discount (allocated
// pro-rata to the lines at posting, Section 2);
// `is_tax_inclusive` says whether the entered
// unit costs include VAT; `warehouse_id` is
// the warehouse the goods land in (one per
// invoice in F7.1); `purchase_order_id` is
// the F7.2 seam (nullable until orders exist).
// The idempotency key is supplied at posting
// (E7.9); the request hash is stored and never
// exposed.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_id')->nullable()->constrained()->nullOnDelete();
            // Plain integer for now: the
            // `purchase_orders` table arrives
            // with F7.2, which converts this to
            // a real FK (the F3.5 → F5.2
            // supplier_id precedent).
            $table->unsignedBigInteger('purchase_order_id')->nullable();
            $table->string('document_number', 32);
            $table->string('status', 16)->default('draft');
            $table->decimal('freight_amount', 18, 4)->default(0);
            $table->string('freight_allocation', 16)->default('by_value');
            $table->decimal('discount_amount', 18, 4)->default(0);
            $table->boolean('is_tax_inclusive')->default(false);
            $table->decimal('total_amount', 18, 4)->default(0);
            $table->string('currency', 3)->default('EGP');
            $table->decimal('exchange_rate', 18, 8)->default(1);
            $table->string('idempotency_key', 128)->nullable();
            $table->string('request_hash', 64)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('posted_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'document_number'], 'purchase_invoices_number_unique');
            $table->unique(['business_id', 'idempotency_key'], 'purchase_invoices_key_unique');
            $table->index(['business_id', 'supplier_id'], 'purchase_invoices_supplier_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_invoices');
    }
};
