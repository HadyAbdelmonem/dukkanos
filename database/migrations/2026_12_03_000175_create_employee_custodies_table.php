<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Employee custodies (F9.7, E9.11): cash issued to an employee,
// settled with expense receipts, the remainder returned in cash
// or carried (left open). The record is the custody ledger: the
// issue posts at once (Dr custody 1421 / Cr the source account)
// and every settlement posts its own journal (Dr the receipt's
// expense category / Cr custody 1421) in the same transaction
// as the row. `settled_amount` / `returned_amount` are
// denormalised sums of the settlement rows / returns — never
// edited by hand. A custody is settled when settled + returned
// equals the amount.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_custodies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('cash_account_id')->nullable()->constrained()->nullOnDelete();
            $table->string('document_number', 32);
            $table->decimal('amount', 18, 4);
            $table->date('issued_date');
            $table->text('purpose')->nullable();
            $table->string('status', 16)->default('open');
            $table->decimal('settled_amount', 18, 4)->default('0.0000');
            $table->decimal('returned_amount', 18, 4)->default('0.0000');
            $table->dateTime('returned_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('issue_journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'document_number'], 'emp_custodies_document_unique');
            $table->index(['business_id', 'employee_id'], 'emp_custodies_employee_idx');
            $table->index(['business_id', 'status', 'issued_date'], 'emp_custodies_status_date_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_custodies');
    }
};
