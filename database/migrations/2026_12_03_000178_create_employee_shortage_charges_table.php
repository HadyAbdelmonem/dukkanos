<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Stock-shortage charges (F9.7, E9.12): a stock-count loss
// charged to an employee, with approval and reason. One charge
// per count line (unique) — the loss stays with the business
// unless an approver moves it onto the employee (Dr employee
// receivables 1422 / Cr inventory adjustments 5300). A
// cash-session shortage needs no row here: F9.2 already posts
// it, and the statement derives it from the session holder.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_shortage_charges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('stock_count_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('stock_count_line_id')->nullable()->constrained('stock_count_lines')->nullOnDelete();
            $table->decimal('amount', 18, 4);
            $table->text('reason');
            $table->foreignId('approver_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->date('charged_at');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['business_id', 'stock_count_line_id'], 'emp_shortage_line_unique');
            $table->index(['business_id', 'employee_id'], 'emp_shortage_employee_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_shortage_charges');
    }
};
