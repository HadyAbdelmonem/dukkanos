<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// F8.10: a cancelled invoice keeps its history
// — the reversal is a separate journal entry,
// the reason and the actor are recorded on the
// invoice, and a copy made by "copy & cancel"
// points back at the original. All columns
// nullable: drafts and posted invoices have
// none of them.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_invoices', function (Blueprint $table): void {
            $table->timestamp('cancelled_at')->nullable()->after('posted_at');
            $table->text('cancel_reason')->nullable()->after('cancelled_at');
            $table->foreignId('cancelled_by')->nullable()->after('cancel_reason')->constrained('users')->nullOnDelete();
            $table->foreignId('reversal_journal_entry_id')->nullable()->after('cancelled_by')->constrained('journal_entries')->nullOnDelete();
            $table->foreignId('copied_from_invoice_id')->nullable()->after('reversal_journal_entry_id')->constrained('sales_invoices')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('sales_invoices', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('copied_from_invoice_id');
            $table->dropConstrainedForeignId('reversal_journal_entry_id');
            $table->dropConstrainedForeignId('cancelled_by');
            $table->dropColumn(['cancelled_at', 'cancel_reason']);
        });
    }
};
