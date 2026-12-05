<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Landed-cost documents (F14.5): a document links one or more
// posted purchase receipts, carries cost components (freight,
// customs, clearing, insurance, other), allocates the total
// across the receipt lines by the chosen method, and posts
// through the Landed Cost Clearing account (1550).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('landed_cost_documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->string('document_number');
            $table->string('allocation_method');
            $table->decimal('total_amount', 18, 4);
            $table->string('status')->default('draft');
            $table->timestamp('posted_at')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'document_number'], 'lcd_business_doc_unique');
            $table->index(['business_id', 'status'], 'lcd_business_status_idx');
        });

        Schema::create('landed_cost_components', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('landed_cost_document_id')->constrained('landed_cost_documents')->cascadeOnDelete();
            $table->string('component_type');
            $table->decimal('amount', 18, 4);
            $table->string('description')->nullable();
            $table->timestamps();

            $table->index(['landed_cost_document_id'], 'lcc_document_idx');
        });

        Schema::create('landed_cost_document_receipts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('landed_cost_document_id')->constrained('landed_cost_documents')->cascadeOnDelete();
            $table->foreignId('purchase_receipt_id')->constrained()->restrictOnDelete();
            $table->timestamps();

            $table->unique(['landed_cost_document_id', 'purchase_receipt_id'], 'lcd_receipt_unique');
        });

        Schema::create('landed_cost_allocations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('landed_cost_document_id')->constrained('landed_cost_documents')->cascadeOnDelete();
            $table->foreignId('purchase_receipt_id')->constrained()->restrictOnDelete();
            $table->foreignId('purchase_receipt_line_id')->constrained('purchase_receipt_lines')->restrictOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->decimal('received_quantity', 18, 3);
            $table->decimal('remaining_quantity', 18, 3);
            $table->decimal('sold_quantity', 18, 3);
            $table->decimal('on_hand_at_posting', 18, 3);
            $table->decimal('basis_value', 18, 4);
            $table->decimal('allocated_amount', 18, 4);
            $table->decimal('inventory_amount', 18, 4);
            $table->decimal('cogs_amount', 18, 4);
            $table->timestamps();

            $table->index(['landed_cost_document_id'], 'lca_document_idx');
            $table->index(['purchase_receipt_id'], 'lca_receipt_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('landed_cost_allocations');
        Schema::dropIfExists('landed_cost_document_receipts');
        Schema::dropIfExists('landed_cost_components');
        Schema::dropIfExists('landed_cost_documents');
    }
};
