<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Report exports (F10.4, E10.9): one row per requested export.
// The file itself lives on Storage disk `local` under
// `report-exports/{business_id}/{token}.{ext}`; the row is the
// audit trail and the expiry record. `token` is the only thing
// that names the file — never a timestamp or a user-supplied
// name, so a job retry overwrites the same path (no duplicate
// files) and no path can cross tenants.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('report_exports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('report_id', 64);
            $table->string('format', 8);
            $table->json('params');
            $table->string('status', 16)->default('pending');
            $table->string('token', 64)->unique();
            $table->string('stored_path')->nullable();
            $table->unsignedInteger('row_count')->nullable();
            $table->text('error')->nullable();
            $table->dateTime('expires_at');
            $table->timestamps();

            $table->index(['business_id', 'status'], 'report_exports_business_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_exports');
    }
};
