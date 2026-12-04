<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// F8.8: sales orders (أوامر بيع) with deposits
// (عربون). Draft → confirmed → partially
// fulfilled → fulfilled / cancelled. A deposit
// is a customer advance (an F5.6 payment with
// no allocations); fulfillment creates + posts
// an invoice per batch and applies the deposit
// to it. The order itself holds no stock and
// posts no journal — only its deposits and its
// fulfillment invoices do.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('customer_id')->constrained('customers')->restrictOnDelete();
            $table->foreignId('salesperson_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('quotation_id')->nullable()->constrained('quotations')->nullOnDelete();
            $table->foreignId('warehouse_id')->nullable()->constrained('warehouses')->nullOnDelete();
            $table->string('document_number', 32);
            $table->string('status', 24)->default('draft');
            $table->decimal('discount_amount', 18, 4)->default('0.0000');
            $table->boolean('is_tax_inclusive')->default(false);
            $table->decimal('subtotal_amount', 18, 4)->default('0.0000');
            $table->decimal('tax_amount', 18, 4)->default('0.0000');
            $table->decimal('total_amount', 18, 4)->default('0.0000');
            $table->string('currency', 3)->default('EGP');
            $table->decimal('exchange_rate', 18, 6)->default('1.000000');
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->text('cancel_reason')->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'branch_id', 'document_number'], 'sales_orders_number_unique');
            $table->index(['business_id', 'customer_id', 'status'], 'sales_orders_customer_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_orders');
    }
};
