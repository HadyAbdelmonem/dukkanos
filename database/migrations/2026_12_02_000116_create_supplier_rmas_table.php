<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// F7.7: a supplier RMA is its own
// document — a defective / warranty
// return to a supplier. Statuses:
// draft / logged / sent / replaced /
// credited / repaired / rejected /
// closed. `customer_return_reference`
// is the customer return's document
// number, if any — the FK lands with
// F8's sales returns.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supplier_rmas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->foreignId('quarantine_warehouse_id')->nullable()->constrained('warehouses')->nullOnDelete();
            $table->string('document_number', 32)->unique();
            $table->string('status', 16)->default('draft');
            $table->string('reason', 255)->nullable();
            $table->string('customer_return_reference', 64)->nullable();
            $table->date('warranty_until')->nullable();
            $table->boolean('out_of_warranty')->default(false);
            $table->string('out_of_warranty_reason', 255)->nullable();
            $table->string('rejected_disposition', 32)->nullable();
            $table->timestamp('logged_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['business_id', 'supplier_id'], 'supplier_rmas_supplier_index');
            $table->index(['business_id', 'status'], 'supplier_rmas_status_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_rmas');
    }
};
