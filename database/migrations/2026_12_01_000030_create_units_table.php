<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('units', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('name_ar');
            $table->string('name_en')->nullable();
            $table->string('symbol');
            // Max decimals a user may enter for a quantity in this
            // unit (0-3, cannot exceed the Quantity storage scale).
            $table->unsignedTinyInteger('precision')->default(0);
            $table->timestamps();

            $table->unique(['business_id', 'name_ar']);
            $table->unique(['business_id', 'symbol']);
            $table->index(['business_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('units');
    }
};
