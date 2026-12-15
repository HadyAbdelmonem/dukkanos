<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// F13.3 stamp duty (ضريبة الدمغة): the rules (config-driven
// with effective dates, like TaxRate and WithholdingRule) and
// the assessments (one per document, with the remittance
// lifecycle).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stamp_duty_rules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->string('document_type', 32); // sales_invoice | receipt | contract
            $table->string('calculation', 16); // fixed | percentage
            $table->decimal('amount', 18, 4)->nullable(); // fixed: the duty per document
            $table->decimal('rate', 5, 2)->nullable(); // percentage: the rate (%)
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->decimal('minimum_amount', 18, 4)->default('0.0000'); // no duty below this document total
            $table->decimal('maximum_amount', 18, 4)->nullable(); // the cap on the duty
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['business_id', 'document_type']);
        });

        Schema::create('stamp_duty_assessments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->string('document_type', 32); // sales_invoice | receipt | contract
            $table->unsignedBigInteger('document_id')->nullable(); // null for a manual assessment
            $table->string('reference')->nullable(); // the manual document reference (e.g. a contract number)
            $table->foreignId('rule_id')->nullable()->constrained('stamp_duty_rules')->nullOnDelete();
            $table->decimal('base_amount', 18, 4);
            $table->decimal('duty_amount', 18, 4);
            $table->string('status', 16)->default('pending'); // pending | remitted | reversed
            $table->date('period_start'); // the first day of the assessment month
            $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->timestamp('remitted_at')->nullable();
            $table->timestamps();

            // MySQL error 1059 (CI run #17): the auto-generated
            // name is 67 chars, over MySQL's 64-char limit.
            $table->unique(['business_id', 'document_type', 'document_id'], 'sda_business_doc_unique');
            $table->index(['business_id', 'status', 'period_start']);
        });

        Schema::create('stamp_duty_remittances', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignId('cash_account_id')->constrained('cash_accounts')->restrictOnDelete();
            $table->date('period_start'); // the first day of the remitted month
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
        Schema::dropIfExists('stamp_duty_remittances');
        Schema::dropIfExists('stamp_duty_assessments');
        Schema::dropIfExists('stamp_duty_rules');
    }
};
