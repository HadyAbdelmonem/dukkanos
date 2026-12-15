<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// VAT returns (F13.1). One frozen row per business per period:
// the numbers as filed, so a filed return never changes even
// when documents are later corrected (corrections go in the
// next period via credit notes).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vat_returns', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->date('period_start');
            $table->date('period_end');
            $table->string('status', 16)->default('draft');
            $table->decimal('output_vat', 18, 4)->default('0');
            $table->decimal('input_vat', 18, 4)->default('0');
            $table->decimal('carried_forward_in', 18, 4)->default('0');
            $table->decimal('carried_forward_out', 18, 4)->default('0');
            $table->decimal('net_payable', 18, 4)->default('0');
            $table->json('breakdown')->nullable();
            $table->foreignId('filed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('filed_at')->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'period_start']);
            $table->index(['business_id', 'period_start']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vat_returns');
    }
};
