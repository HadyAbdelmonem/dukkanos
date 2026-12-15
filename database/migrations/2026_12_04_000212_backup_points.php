<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// One row per intended hourly restore point (F12.11). A missed hour
// gets a `missed` row with no file — a missed run is never displayed
// as successful. The (business_id, intended_at) unique key is the
// idempotency guarantee: two workers for the same tenant/hour can
// only ever create one point.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('backup_points', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->dateTime('intended_at');
            $table->dateTime('started_at')->nullable();
            $table->dateTime('finished_at')->nullable();
            $table->string('status', 32)->default('pending');
            $table->string('retention_class', 16)->default('hourly');
            $table->string('storage_path')->nullable();
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->string('checksum', 64)->nullable();
            $table->json('manifest')->nullable();
            $table->text('failure_reason')->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'intended_at']);
            $table->index(['business_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('backup_points');
    }
};
