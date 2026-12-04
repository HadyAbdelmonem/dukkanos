<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Owner transactions (F9.4, E9.7): other income, owner drawings
// and capital injections. One row is one document: creating it
// posts the movement + the journal in the same transaction, so a
// record never exists without its posting. The kind decides the
// journal — other income credits a user-selected income account
// (4500 by default), a drawing debits owner drawings 3200, a
// capital injection credits owner capital 3100 — and the three
// kinds are never confused with sales, expenses or transfers:
// the list is built from this table, not from a movement filter.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('owner_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('cash_account_id')->constrained()->restrictOnDelete();
            $table->foreignId('gl_account_id')->constrained('chart_of_accounts')->restrictOnDelete();
            $table->string('kind', 24);
            $table->string('document_number', 32);
            $table->date('occurred_at');
            $table->decimal('amount', 18, 4);
            $table->string('currency', 3);
            $table->string('status', 16)->default('posted');
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->foreignId('reversal_journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->foreignId('reversed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('reversed_at')->nullable();
            $table->text('reversal_reason')->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'kind', 'document_number'], 'owner_transactions_number_unique');
            $table->index(['business_id', 'kind', 'status'], 'owner_transactions_kind_idx');
            $table->index(['business_id', 'cash_account_id'], 'owner_transactions_account_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('owner_transactions');
    }
};
