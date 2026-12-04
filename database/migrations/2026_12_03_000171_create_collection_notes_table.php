<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Collection notes / call log (F9.6, E9.9): the human record of a
// collections contact — a call, a visit, a message, or anything
// else — with its outcome. A note never moves money; a note with
// outcome `promised` does not create a promise on its own (the
// promise is a separate record, created explicitly).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('collection_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('sales_invoice_id')->nullable()->constrained('sales_invoices')->nullOnDelete();
            $table->string('type', 16);
            $table->text('note');
            $table->string('outcome', 16);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['business_id', 'customer_id', 'created_at'], 'col_notes_customer_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('collection_notes');
    }
};
