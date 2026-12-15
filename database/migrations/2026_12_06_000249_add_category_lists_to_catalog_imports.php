<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Catalog import category lists (F3.7 fix): the dry-run
// records which new categories the file will auto-create
// (`new_categories`), and the apply job records which ones
// it actually created (`created_categories`), so the owner
// can review the names before applying and after.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('catalog_imports', function (Blueprint $table): void {
            $table->json('new_categories')->nullable();
            $table->json('created_categories')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('catalog_imports', function (Blueprint $table): void {
            $table->dropColumn(['new_categories', 'created_categories']);
        });
    }
};
