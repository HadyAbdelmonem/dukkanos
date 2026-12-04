<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Employee advances (F9.7, E9.12): cash issued to an employee,
// repaid in cash against a schedule. The issue posts at once
// (Dr employee receivables 1422 / Cr the cashbox — the matrix
// row is cash-only) and every repayment posts its own journal
// (Dr cash / Cr 1422) in the same transaction as the row.
// `repaid_amount` is a denormalised sum of the repayment rows —
// never edited by hand. Payroll deduction is later (there is
// no payroll module); the schedule tracks installments and
// manual repayment settles them.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_advances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('cash_account_id')->nullable()->constrained()->nullOnDelete();
            $table->string('document_number', 32);
            $table->decimal('amount', 18, 4);
            $table->date('issued_date');
            $table->string('status', 16)->default('open');
            $table->decimal('repaid_amount', 18, 4)->default('0.0000');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('issue_journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'document_number'], 'emp_advances_document_unique');
            $table->index(['business_id', 'employee_id'], 'emp_advances_employee_idx');
            $table->index(['business_id', 'status', 'issued_date'], 'emp_advances_status_date_idx');
        });

        Schema::create('employee_advance_installments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('advance_id')->constrained('employee_advances')->cascadeOnDelete();
            $table->date('due_date');
            $table->decimal('amount', 18, 4);
            $table->decimal('paid_amount', 18, 4)->default('0.0000');
            $table->string('status', 16)->default('pending');
            $table->dateTime('paid_at')->nullable();
            $table->timestamps();

            $table->index(['business_id', 'advance_id', 'due_date'], 'emp_adv_installments_idx');
        });

        Schema::create('employee_advance_repayments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('advance_id')->constrained('employee_advances')->cascadeOnDelete();
            $table->foreignId('cash_account_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('amount', 18, 4);
            $table->date('repaid_at');
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->timestamps();

            $table->index(['business_id', 'advance_id'], 'emp_adv_repayments_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_advance_repayments');
        Schema::dropIfExists('employee_advance_installments');
        Schema::dropIfExists('employee_advances');
    }
};
