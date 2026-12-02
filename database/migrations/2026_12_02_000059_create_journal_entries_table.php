<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Journal entries (F4.4, ERD). The unique
// [business, source_type, source_id] index is
// the database guard behind idempotent posting
// (E4.3); `payload_hash` lets a retry with a
// changed payload be told apart from a retry
// of the same payload.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('journal_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('period_id')->constrained('accounting_periods')->restrictOnDelete();
            $table->string('source_type', 64);
            $table->unsignedBigInteger('source_id');
            $table->string('document_number', 64);
            $table->string('currency', 3);
            $table->decimal('exchange_rate', 18, 8);
            $table->string('status', 10)->default('posted');
            $table->foreignId('reversed_by_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->string('payload_hash', 64);
            $table->timestamps();

            $table->unique(['business_id', 'source_type', 'source_id'], 'journal_entries_source_unique');
            $table->index(['business_id', 'status']);
            $table->index(['business_id', 'document_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('journal_entries');
    }
};
