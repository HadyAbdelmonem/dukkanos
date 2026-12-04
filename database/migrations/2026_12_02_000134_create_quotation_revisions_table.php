<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// F8.7: the revision history of a
// quotation. Every edit of a SENT
// quotation snapshots the state it replaces
// (version, lines + totals + validity +
// notes) before the edit lands. Drafts are
// edited freely without a revision (they
// are un-sent). The snapshot is JSON — a
// revision is a record, never re-priced.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quotation_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quotation_id')->constrained('quotations')->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->json('snapshot');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['quotation_id', 'version'], 'quotation_revisions_version_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quotation_revisions');
    }
};
