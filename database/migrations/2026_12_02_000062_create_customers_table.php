<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('group_id')->nullable()->constrained('customer_groups')->nullOnDelete();
            $table->string('code');
            $table->string('name');
            $table->string('phone')->nullable();
            $table->string('tax_id')->nullable();
            $table->decimal('credit_limit', 18, 4)->default(0);
            $table->unsignedInteger('payment_terms_days')->default(0);
            $table->foreignId('default_price_list_id')->nullable()->constrained('price_lists')->nullOnDelete();
            $table->string('status')->default('active');
            $table->text('notes')->nullable();
            $table->decimal('opening_balance', 18, 4)->default(0);
            $table->json('tags')->nullable();
            $table->boolean('is_walk_in')->default(false);
            $table->timestamps();

            $table->unique(['business_id', 'code']);
            $table->unique(['business_id', 'phone']);
            $table->index(['business_id', 'status']);
            $table->index(['business_id', 'group_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customers');
    }
};
