<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Accounting Batch A (audit: Journals/Create had no بيان/وصف):
// nullable memo on the journal entry and on each line. Nullable
// and additive only — existing postings keep working unchanged.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('journal_entries', function (Blueprint $table) {
            $table->string('description', 512)->nullable();
        });

        Schema::table('journal_entry_lines', function (Blueprint $table) {
            $table->string('description', 512)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('journal_entries', function (Blueprint $table) {
            $table->dropColumn('description');
        });

        Schema::table('journal_entry_lines', function (Blueprint $table) {
            $table->dropColumn('description');
        });
    }
};
