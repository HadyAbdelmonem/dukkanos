<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * F12.8 — customer merge target. When a duplicate customer is merged
     * into a survivor, the duplicate is archived and this points at the
     * survivor (the redirect). The column is nullable and nullOnDelete:
     * deleting the survivor must never cascade into the duplicate.
     */
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table): void {
            $table->foreignId('merged_into_customer_id')
                ->nullable()
                ->after('is_walk_in')
                ->constrained('customers')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('merged_into_customer_id');
        });
    }
};
