<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// F8.1: the price-list resolution chain is
// customer -> group -> default (Roadmap §Phase 8).
// The group step needs a list on the group.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customer_groups', function (Blueprint $table): void {
            $table->foreignId('default_price_list_id')
                ->nullable()
                ->after('is_active')
                ->constrained('price_lists')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('customer_groups', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('default_price_list_id');
        });
    }
};
