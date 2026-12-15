<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Custody settlement receipts (F9.7, E9.11): one row is one
// expense receipt against a custody. The row IS the posting:
// the journal (Dr the receipt's expense category / Cr custody
// 1421) lands in the same transaction as the row, so a receipt
// can never be settled twice — a second settlement with the
// same receipt number on the same custody is refused. The
// receipt's photo attaches to this row via AttachmentService.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_custody_settlements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('custody_id')->constrained('employee_custodies')->cascadeOnDelete();
            $table->foreignId('gl_account_id')->nullable()->constrained('chart_of_accounts')->nullOnDelete();
            $table->decimal('amount', 18, 4);
            $table->text('description');
            $table->string('receipt_number', 64)->nullable();
            $table->date('settled_at');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->timestamps();

            $table->index(['business_id', 'custody_id'], 'emp_custody_settlements_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_custody_settlements');
    }
};
