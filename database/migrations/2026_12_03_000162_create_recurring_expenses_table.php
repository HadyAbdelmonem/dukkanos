<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// F9.3: recurring expense templates. The template IS the
// authorisation for its generated expenses: generation creates
// the expense ACCRUED (journal posted) but never moves cash —
// a generated expense is unpaid until someone pays it
// explicitly. `next_due_at` advances in the same transaction as
// the generated expense, and the UNIQUE index on the expense's
// (recurring_expense_id, occurrence_date) is the backstop that
// stops two racing workers from duplicating one occurrence.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recurring_expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('gl_account_id')->constrained('chart_of_accounts')->restrictOnDelete();
            $table->foreignId('supplier_id')->nullable()->constrained()->nullOnDelete();
            $table->string('recurring_number', 32);
            $table->decimal('amount', 18, 4);
            $table->decimal('tax_amount', 18, 4)->default('0.0000');
            $table->string('currency', 3);
            $table->string('frequency', 16);
            $table->unsignedInteger('interval')->default(1);
            $table->date('next_due_at');
            $table->date('ends_at')->nullable();
            $table->string('status', 16)->default('active');
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['business_id', 'recurring_number'], 'recurring_expenses_number_unique');
            $table->index(['business_id', 'status', 'next_due_at'], 'recurring_expenses_due_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recurring_expenses');
    }
};
