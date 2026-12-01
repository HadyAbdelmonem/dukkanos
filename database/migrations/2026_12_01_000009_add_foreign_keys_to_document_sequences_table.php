<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Document-sequence foreign keys (F2.3, promised by the F1.5
     * migration). Businesses are archived, never hard-deleted, so the
     * business FK restricts deletes; a deleted branch releases its
     * sequences to business level (nullOnDelete).
     */
    public function up(): void
    {
        Schema::table('document_sequences', function (Blueprint $table) {
            $table->foreign('business_id')->references('id')->on('businesses')->restrictOnDelete();
            $table->foreign('branch_id')->references('id')->on('branches')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('document_sequences', function (Blueprint $table) {
            $table->dropForeign(['business_id']);
            $table->dropForeign(['branch_id']);
        });
    }
};
