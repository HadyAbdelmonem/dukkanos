<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// F9.3: expenses. Creating an expense recognises it at once —
// the accrual journal (Dr category / Cr expense_payables 2120)
// posts in the same transaction as the row, so an expense is
// never a bare cash-out and never an unposted promise. The
// status is derived from what the movement ledger says is paid:
// unpaid / partially_paid / paid (+ cancelled). `paid_amount`
// is NOT stored — it is the sum of the expense's POSTED
// `expense_payout` movements, so the ledger stays the single
// source of truth and the number cannot drift.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('gl_account_id')->constrained('chart_of_accounts')->restrictOnDelete();
            $table->foreignId('supplier_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('recurring_expense_id')->nullable()->constrained()->nullOnDelete();
            $table->string('expense_number', 32);
            $table->date('incurred_at');
            $table->date('occurrence_date')->nullable();
            $table->decimal('total_amount', 18, 4);
            $table->decimal('tax_amount', 18, 4)->default('0.0000');
            $table->string('currency', 3);
            $table->string('status', 16)->default('unpaid');
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('cancelled_at')->nullable();
            $table->text('cancel_reason')->nullable();
            $table->foreignId('accrual_journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->foreignId('cancel_journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->timestamps();

            $table->unique(['business_id', 'expense_number'], 'expenses_number_unique');
            $table->unique(['recurring_expense_id', 'occurrence_date'], 'expenses_recurring_occurrence_unique');
            $table->index(['business_id', 'gl_account_id'], 'expenses_category_idx');
            $table->index(['business_id', 'status'], 'expenses_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('expenses');
    }
};
