<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// F8.2: the sales invoice header. Draft →
// posted; posting issues the stock, posts
// the sales + COGS journals and (through
// the checkout action) records the receipt
// in one transaction. `customer_id` is the
// buyer (the walk-in customer when none is
// picked — see EnsureWalkInCustomerAction);
// `warehouse_id` is the warehouse the goods
// issue from (one per invoice in F8.2);
// `discount_amount` is the invoice-level
// discount (allocated pro-rata to the lines
// at posting, Section 2); `is_tax_inclusive`
// says whether the entered prices include
// VAT. The idempotency key is supplied at
// posting (E8.5); the request hash is stored
// and never exposed.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_id')->nullable()->constrained()->nullOnDelete();
            $table->string('document_number', 32);
            $table->string('status', 16)->default('draft');
            $table->decimal('discount_amount', 18, 4)->default(0);
            $table->boolean('is_tax_inclusive')->default(false);
            $table->decimal('subtotal_amount', 18, 4)->default(0);
            $table->decimal('tax_amount', 18, 4)->default(0);
            $table->decimal('total_amount', 18, 4)->default(0);
            $table->string('currency', 3)->default('EGP');
            $table->decimal('exchange_rate', 18, 8)->default(1);
            $table->string('idempotency_key', 128)->nullable();
            $table->string('request_hash', 64)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('posted_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'document_number'], 'sales_invoices_number_unique');
            $table->unique(['business_id', 'idempotency_key'], 'sales_invoices_key_unique');
            $table->index(['business_id', 'customer_id'], 'sales_invoices_customer_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_invoices');
    }
};
