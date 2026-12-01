<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('price_history', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            // Which price changed (deviation from the ERD — the ERD
            // has only product_id; without these the history cannot
            // say which unit/list/variant price moved).
            $table->unsignedBigInteger('variant_id')->nullable();
            $table->unsignedBigInteger('unit_id')->nullable();
            $table->unsignedBigInteger('price_list_id')->nullable();
            // The exact price row (plain id, no FK — history must
            // survive the row being deleted later); undo-by-reversal
            // restores through it.
            $table->unsignedBigInteger('product_price_id')->nullable();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('change_type');
            $table->decimal('old_value', 18, 4)->nullable();
            $table->decimal('new_value', 18, 4)->nullable();
            $table->text('reason')->nullable();
            // Groups the rows of one bulk update (deviation from
            // the ERD — undo-by-reversal needs it).
            $table->string('batch_id')->nullable();
            // History is immutable: created_at only.
            $table->timestamp('created_at')->nullable();

            $table->index(['business_id', 'product_id']);
            $table->index(['batch_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('price_history');
    }
};
