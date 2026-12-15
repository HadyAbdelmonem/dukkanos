<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Additive: one row per website sale reference. The unique reference is the
 * idempotency guard for the shop bridge. No existing table is touched.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bridge_receipts', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('business_id');
            $table->string('reference', 64)->unique();
            $table->string('status', 20);
            $table->unsignedBigInteger('invoice_id')->nullable();
            $table->string('reason')->nullable();
            $table->string('request_hash', 64)->nullable();
            $table->json('result')->nullable();
            $table->timestamps();

            $table->index(['business_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bridge_receipts');
    }
};
