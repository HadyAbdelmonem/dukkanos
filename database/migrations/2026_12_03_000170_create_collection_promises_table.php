<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Collection promises (F9.6, E9.9): a promise to pay. The promise
// stores the customer's total outstanding at creation
// (`outstanding_at_promise`) so kept/broken is derived, never
// guessed: kept when the outstanding has dropped by at least the
// promised amount, broken when the promised date passed without
// that drop. A broken promise never flips back to kept — a late
// payment earns a new promise, not a rewrite of history.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('collection_promises', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('sales_invoice_id')->nullable()->constrained('sales_invoices')->nullOnDelete();
            $table->decimal('amount', 18, 4);
            $table->decimal('outstanding_at_promise', 18, 4);
            $table->date('promised_date');
            $table->text('note')->nullable();
            $table->string('status', 16)->default('promised');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('resolved_at')->nullable();
            $table->text('cancelled_reason')->nullable();
            $table->timestamps();

            $table->index(['business_id', 'customer_id'], 'col_promises_customer_idx');
            $table->index(['business_id', 'status', 'promised_date'], 'col_promises_status_date_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('collection_promises');
    }
};
