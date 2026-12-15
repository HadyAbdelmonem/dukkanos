<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// System-role → GL account mappings (F4.2, ERD).
// One row per (business, system_role). A mapped
// account cannot be deleted (restrictOnDelete) —
// accounts are never deleted anyway, but the DB
// enforces it. An unmapped role has no row.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('account_mappings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->string('system_role', 64);
            $table->foreignId('gl_account_id')->constrained('chart_of_accounts')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['business_id', 'system_role']);
            $table->index(['business_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('account_mappings');
    }
};
