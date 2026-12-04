<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Collection reminders (F9.6, E9.9): the history of every reminder
// sent (or attempted) to a customer. Delivery is never claimed
// without provider confirmation: a WhatsApp click-to-send reminder
// is `clicked` when the user opens the link — nothing more — and
// `delivered` exists only for a future provider webhook. SMS and
// email have no provider configured in v1, so those reminders are
// recorded as `not_sent` with the reason `no_provider_configured`.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('collection_reminders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('sales_invoice_id')->nullable()->constrained('sales_invoices')->nullOnDelete();
            $table->string('channel', 16);
            $table->string('template_key', 16);
            $table->text('rendered_text');
            $table->string('status', 16)->default('pending');
            $table->string('provider_reference', 128)->nullable();
            $table->string('failure_reason', 64)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['business_id', 'customer_id', 'created_at'], 'col_reminders_customer_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('collection_reminders');
    }
};
