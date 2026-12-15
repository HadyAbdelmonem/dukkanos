<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// One line per cash account on a day close (F9.8, E9.13/E9.14).
// `categories` is the frozen snapshot: a map of category name to
// SIGNED decimal string (outflows negative), so expected_close ==
// opening_balance + Σ categories exactly. `actual_close` is the
// counted/statement balance typed by the closer (null = unmeasured,
// not zero); `variance` is stored as actual − expected. A line exists
// only for accounts with a non-zero opening or any movement that day.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('day_close_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('day_close_id')->constrained()->cascadeOnDelete();
            $table->foreignId('cash_account_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('opening_balance', 18, 4);
            $table->decimal('expected_close', 18, 4);
            $table->decimal('actual_close', 18, 4)->nullable();
            $table->decimal('variance', 18, 4)->nullable();
            $table->json('categories');
            $table->timestamps();

            $table->unique(['day_close_id', 'cash_account_id'], 'day_close_lines_close_account_unique');
            $table->index(['day_close_id', 'branch_id'], 'day_close_lines_branch_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('day_close_lines');
    }
};
