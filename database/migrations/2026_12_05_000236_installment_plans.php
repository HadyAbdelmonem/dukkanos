<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// F15.1: installment plans + their schedule rows. A plan sits on
// a POSTED sales invoice; the schedule covers the contract balance
// (the invoice total minus the down payment). The plan snapshots
// the late-fee policy at creation (D2); the rows carry their own
// fee amounts so the ledger reconciles per row.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('installment_plans', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sales_invoice_id')->constrained()->cascadeOnDelete();
            $table->string('guarantor_name')->nullable();
            $table->string('guarantor_phone', 30)->nullable();
            $table->string('guarantor_national_id', 30)->nullable();
            $table->decimal('down_payment_amount', 18, 4)->default('0.0000');
            $table->foreignId('down_payment_payment_id')->nullable()->constrained('payments')->nullOnDelete();
            $table->decimal('total_amount', 18, 4);
            $table->unsignedInteger('installment_count');
            $table->string('interval', 10)->default('monthly');
            $table->date('start_date');
            $table->decimal('late_fee_percent', 5, 2)->default('0.00');
            $table->unsignedInteger('late_fee_grace_days')->default(0);
            $table->string('status', 20)->default('active');
            $table->unsignedInteger('restructure_count')->default(0);
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $table->timestamps();

            // One active plan per invoice (D1).
            // No unique index on (business, invoice, status):
            // a second cancelled/completed plan for the same
            // invoice must be possible after a re-plan, so the
            // "one active plan per invoice" rule lives in
            // CreateInstallmentPlanAction (D1), not the schema.
            $table->index(['business_id', 'status'], 'inp_business_status_idx');
            $table->index(['business_id', 'customer_id'], 'inp_business_customer_idx');
        });

        Schema::create('installment_rows', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('installment_plan_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('number');
            $table->date('due_date');
            $table->decimal('amount', 18, 4);
            $table->decimal('fee_amount', 18, 4)->default('0.0000');
            $table->decimal('waived_fee_amount', 18, 4)->default('0.0000');
            $table->foreignId('fee_journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->string('status', 20)->default('pending');
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            $table->unique(['installment_plan_id', 'number'], 'inr_plan_number_unique');
            $table->index(['installment_plan_id', 'due_date'], 'inr_plan_due_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('installment_rows');
        Schema::dropIfExists('installment_plans');
    }
};
