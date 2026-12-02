<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Chart of accounts (F4.1, ERD): one tree per
// business. `parent_id` is restrictOnDelete — a
// parent with children cannot be deleted by the
// database; the Action refuses it first.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chart_of_accounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('chart_of_accounts')->restrictOnDelete();
            $table->string('code', 16);
            $table->string('name_ar', 128);
            $table->string('name_en', 128)->nullable();
            $table->string('account_type', 20);
            $table->string('normal_balance', 10);
            $table->boolean('is_system')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['business_id', 'code']);
            $table->index(['business_id', 'parent_id']);
            $table->index(['business_id', 'account_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chart_of_accounts');
    }
};
