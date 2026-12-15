<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// One row per restore attempt (F12.11). The preview, the
// pre-restore point, and the outcome (including a rollback) are all
// recorded here — a restore is never silent.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('backup_restores', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('backup_point_id')->constrained('backup_points')->cascadeOnDelete();
            $table->foreignId('pre_restore_backup_point_id')->nullable()->constrained('backup_points')->nullOnDelete();
            $table->foreignId('requested_by')->constrained('users')->cascadeOnDelete();
            $table->string('status', 32)->default('pending');
            $table->json('preview')->nullable();
            $table->json('verification')->nullable();
            $table->text('failure_reason')->nullable();
            $table->dateTime('started_at')->nullable();
            $table->dateTime('finished_at')->nullable();
            $table->timestamps();

            $table->index(['business_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('backup_restores');
    }
};
