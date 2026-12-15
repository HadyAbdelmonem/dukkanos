<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Catalog import brand lists (F3.7 fix): the dry-run
// records which new brands the file will auto-create
// (`new_brands`), and the apply job records which ones
// it actually created (`created_brands`), so the owner
// can review the names before applying and after.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('catalog_imports', function (Blueprint $table): void {
            $table->json('new_brands')->nullable();
            $table->json('created_brands')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('catalog_imports', function (Blueprint $table): void {
            $table->dropColumn(['new_brands', 'created_brands']);
        });
    }
};
