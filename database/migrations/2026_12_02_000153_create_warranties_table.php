<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// F8.15: a warranty card (بطاقة ضمان) — basic pilot warranty
// registration linked to a customer, a posted sales invoice line
// and a product, with the serial/lot when available, the coverage
// dates and the terms. The stored status is only active / voided;
// expiry is computed from the coverage end date, never stored.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('warranties', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained('customers')->restrictOnDelete();
            $table->foreignId('sales_invoice_id')->constrained('sales_invoices')->restrictOnDelete();
            $table->foreignId('sales_invoice_line_id')->constrained('sales_invoice_lines')->restrictOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->foreignId('variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
            $table->string('warranty_number', 32);
            $table->string('serial_number', 64)->nullable();
            $table->string('lot_number', 64)->nullable();
            $table->date('coverage_start_date');
            $table->date('coverage_end_date');
            $table->text('terms')->nullable();
            $table->string('status', 16)->default('active');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->text('void_reason')->nullable();
            $table->timestamps();

            // A serial identifies one physical unit: unique per
            // (business, product) when present. MySQL treats NULLs
            // as distinct, so several no-serial cards coexist.
            $table->unique(['business_id', 'product_id', 'serial_number'], 'warranties_serial_unique');
            $table->index(['business_id', 'customer_id', 'status'], 'warranties_customer_status_idx');
            $table->index(['business_id', 'serial_number'], 'warranties_serial_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('warranties');
    }
};
