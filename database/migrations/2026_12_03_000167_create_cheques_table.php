<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Cheques (F9.5, E9.8): customer cheques received and supplier
// cheques issued. One row is one cheque: receiving one posts at
// once (Dr cheques under collection 1430 / Cr receivables) and
// issuing one posts at once (Dr payables / Cr cheques payable
// 2300), so a cheque never exists without its posting. Every
// status transition posts its own journal (or none, for the
// deposit — the money has not moved) in the same transaction
// as the status change. The same bank + cheque number cannot
// be recorded twice in the same direction.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cheques', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->string('direction', 16);
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('supplier_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('endorsed_to_supplier_id')->nullable()->constrained('suppliers')->nullOnDelete();
            $table->foreignId('deposit_account_id')->nullable()->constrained('cash_accounts')->nullOnDelete();
            $table->foreignId('issued_from_account_id')->nullable()->constrained('cash_accounts')->nullOnDelete();
            $table->string('bank_name', 128);
            $table->string('cheque_number', 64);
            $table->string('document_number', 32);
            $table->decimal('amount', 18, 4);
            $table->string('currency', 3);
            $table->string('status', 16)->default('in_hand');
            $table->date('received_at')->nullable();
            $table->date('issued_at')->nullable();
            $table->date('due_date');
            $table->dateTime('deposited_at')->nullable();
            $table->dateTime('collected_at')->nullable();
            $table->dateTime('cleared_at')->nullable();
            $table->dateTime('bounced_at')->nullable();
            $table->dateTime('returned_at')->nullable();
            $table->dateTime('endorsed_at')->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->decimal('bounce_fee_amount', 18, 4)->default('0.0000');
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('receipt_journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->foreignId('settlement_journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->foreignId('fee_journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->timestamps();

            $table->unique(['business_id', 'direction', 'bank_name', 'cheque_number'], 'cheques_number_unique');
            $table->unique(['business_id', 'direction', 'document_number'], 'cheques_document_unique');
            $table->index(['business_id', 'direction', 'status'], 'cheques_direction_status_idx');
            $table->index(['business_id', 'due_date', 'status'], 'cheques_due_idx');
            $table->index(['business_id', 'customer_id'], 'cheques_customer_idx');
            $table->index(['business_id', 'supplier_id'], 'cheques_supplier_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cheques');
    }
};
