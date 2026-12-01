<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Label templates (F3.8): per-business, sizes in
// millimetres, a column count for the sheet grid, and
// which fields the label shows.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('label_templates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->string('name');
            $table->decimal('width_mm', 6, 1);
            $table->decimal('height_mm', 6, 1);
            $table->unsignedTinyInteger('columns')->default(1);
            $table->boolean('show_name')->default(true);
            $table->boolean('show_price')->default(true);
            $table->boolean('show_sku')->default(true);
            $table->boolean('is_default')->default(false);
            $table->timestamps();

            $table->index(['business_id', 'is_default']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('label_templates');
    }
};
