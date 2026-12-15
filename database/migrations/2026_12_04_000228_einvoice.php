<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// F13.4 e-invoice / e-receipt integration: the per-business
// ETA connection (the credentials are encrypted) and the
// submissions (one per document, with the ETA UUIDs and the
// stored payload so a retry resubmits the same document).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('einvoice_connections', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->string('environment', 16); // sandbox | production
            $table->text('client_id'); // encrypted
            $table->text('client_secret'); // encrypted
            $table->string('seller_tin', 9);
            $table->string('branch_id', 64); // the ETA branch id for this business
            $table->text('webhook_secret')->nullable(); // encrypted
            $table->string('status', 16)->default('disconnected'); // connected | disconnected | error
            $table->timestamp('last_health_at')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps();

            $table->unique('business_id');
        });

        Schema::create('einvoice_submissions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->string('document_type', 32); // sales_invoice | sales_return
            $table->unsignedBigInteger('document_id');
            $table->string('channel', 8); // b2b | b2c
            $table->string('idempotency_key', 64);
            $table->string('status', 16)->default('draft'); // draft | built | submitted | cleared | rejected | cancelled
            $table->string('submission_uuid', 64)->nullable();
            $table->string('document_uuid', 64)->nullable();
            $table->text('qr_code')->nullable();
            $table->json('payload')->nullable(); // the ETA v1.0 document (the retry resubmits this exact payload)
            $table->unsignedInteger('attempts')->default(0);
            $table->text('last_error')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('cleared_at')->nullable();
            $table->timestamps();

            // The default names would exceed MySQL's 64-char
            // index limit (the guard is IndexNameLengthTest).
            $table->unique(['business_id', 'document_type', 'document_id'], 'einv_sub_doc_unique');
            $table->unique(['business_id', 'idempotency_key'], 'einv_sub_key_unique');
            $table->index(['business_id', 'status']);
            $table->index(['business_id', 'submission_uuid']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('einvoice_submissions');
        Schema::dropIfExists('einvoice_connections');
    }
};
