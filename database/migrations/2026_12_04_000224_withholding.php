<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// F13.2 withholding/deduction taxes: the rules (config-driven
// with effective dates, like TaxRate) and the deductions (one
// per payment, with the certificate reference and the
// remittance/claim lifecycle).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('withholding_rules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->string('category', 32); // supplies | contracting | services | commissions | professional
            $table->decimal('rate', 5, 2);
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->decimal('minimum_amount', 18, 4)->default('300.0000');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['business_id', 'category']);
        });

        Schema::create('withholding_deductions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignId('payment_id')->constrained('payments')->cascadeOnDelete();
            $table->foreignId('rule_id')->nullable()->constrained('withholding_rules')->nullOnDelete();
            $table->string('direction', 16); // payable | receivable
            $table->string('party_type', 16); // supplier | customer
            $table->unsignedBigInteger('party_id');
            $table->string('category', 32);
            $table->decimal('rate', 5, 2);
            $table->decimal('base_amount', 18, 4);
            $table->decimal('withheld_amount', 18, 4);
            $table->string('certificate_number')->nullable();
            $table->date('certificate_date')->nullable();
            $table->string('status', 16)->default('pending'); // pending | remitted | claimed | reversed
            $table->date('period_start'); // the first day of the Form 41 quarter
            $table->timestamp('remitted_at')->nullable();
            $table->timestamp('claimed_at')->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'payment_id']);
            $table->index(['business_id', 'status', 'period_start']);
        });
        Schema::create('withholding_remittances', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignId('cash_account_id')->constrained('cash_accounts')->restrictOnDelete();
            $table->date('period_start'); // the first day of the Form 41 quarter
            $table->decimal('total_amount', 18, 4);
            $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->foreignId('remitted_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('remitted_at');
            $table->timestamps();

            $table->index(['business_id', 'period_start']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('withholding_remittances');
        Schema::dropIfExists('withholding_deductions');
        Schema::dropIfExists('withholding_rules');
    }
};
