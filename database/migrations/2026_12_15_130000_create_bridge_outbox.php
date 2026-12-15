<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Additive: the queue of stock/price changes waiting to reach the website.
 *
 * InfinityFree drops HTTP requests coming from a datacenter host, so DukkanOS
 * cannot call the site directly. DukkanOS enqueues the change the moment it
 * happens and the site drains this queue on its next request — the change is
 * still event-driven, it just travels the only direction the hosting allows.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bridge_outbox', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('business_id');
            $table->string('sku', 64);
            $table->string('quantity', 32)->nullable();
            $table->string('price', 32)->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamps();

            $table->index(['delivered_at', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bridge_outbox');
    }
};
