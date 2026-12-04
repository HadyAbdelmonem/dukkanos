<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// F8.15: a warranty claim (مطالبة ضمان) — the claim-status tracking
// on a warranty card. Lifecycle: filed → in_review → approved →
// resolved → closed; filed / in_review → rejected → closed. Each
// status change is audited; the claim itself is never edited in
// place beyond its status and resolution notes.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('warranty_claims', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignId('warranty_id')->constrained('warranties')->cascadeOnDelete();
            $table->string('status', 16)->default('filed');
            $table->text('description');
            $table->text('resolution_notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            $table->index(['business_id', 'warranty_id', 'status'], 'warranty_claims_warranty_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('warranty_claims');
    }
};
