<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// In-app bug reports (F12.14). One row per report: who filed it,
// what happened, where, how bad — plus the diagnostics captured
// automatically (the request id, the app version, the user agent)
// so support can find the exact log lines.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('support_reports', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('request_id', 128)->nullable();
            $table->string('title', 255);
            $table->text('description');
            $table->string('page', 500)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->string('app_version', 64)->nullable();
            $table->string('severity', 16)->default('normal');
            $table->string('status', 16)->default('open');
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->index(['business_id', 'status']);
            $table->index(['business_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('support_reports');
    }
};
