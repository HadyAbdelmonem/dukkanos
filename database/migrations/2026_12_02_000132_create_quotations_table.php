<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// F8.7: quotations (عروض أسعار). A priced
// offer to a customer: draft → sent →
// accepted / expired / rejected. The
// validity date bounds the quoted prices;
// an accepted quotation converts once
// into a DRAFT sales invoice (converted_
// invoice_id). The version bumps on every
// revision of a SENT quotation (the old
// version is snapshotted into quotation_
// revisions). Quotations are never hard-
// deleted except as drafts (F8.7).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quotations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('customer_id')->constrained('customers')->restrictOnDelete();
            $table->foreignId('salesperson_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('converted_invoice_id')->nullable()->constrained('sales_invoices')->nullOnDelete();
            $table->string('document_number', 32);
            $table->string('status', 16)->default('draft');
            $table->unsignedInteger('version')->default(1);
            $table->date('valid_until')->nullable();
            $table->decimal('discount_amount', 18, 4)->default('0.0000');
            $table->boolean('is_tax_inclusive')->default(false);
            $table->decimal('subtotal_amount', 18, 4)->default('0.0000');
            $table->decimal('tax_amount', 18, 4)->default('0.0000');
            $table->decimal('total_amount', 18, 4)->default('0.0000');
            $table->string('currency', 3)->default('EGP');
            $table->decimal('exchange_rate', 18, 6)->default('1.000000');
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'branch_id', 'document_number'], 'quotations_number_unique');
            $table->unique(['business_id', 'converted_invoice_id'], 'quotations_converted_unique');
            $table->index(['business_id', 'customer_id', 'status'], 'quotations_customer_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quotations');
    }
};
