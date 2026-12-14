<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cancelling a posted sales return by reversal (the invoice's F8.10
 * flow, applied to the return): the header keeps its history, the
 * reversal journal and the stock going back out are linked to it, and
 * the reason is on the document.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_returns', function (Blueprint $table): void {
            $table->timestamp('cancelled_at')->nullable()->after('posted_at');
            $table->string('cancel_reason', 500)->nullable()->after('cancelled_at');
            $table->unsignedBigInteger('cancelled_by')->nullable()->after('cancel_reason');
            $table->unsignedBigInteger('reversal_journal_entry_id')->nullable()->after('cancelled_by');
        });
    }

    public function down(): void
    {
        Schema::table('sales_returns', function (Blueprint $table): void {
            $table->dropColumn(['cancelled_at', 'cancel_reason', 'cancelled_by', 'reversal_journal_entry_id']);
        });
    }
};
