<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// F8.3: per-branch numbering needs a
// per-branch unique index. The service
// allocates INV- numbers per (business,
// branch, type), so branch A's INV-0001
// and branch B's INV-0001 are different
// documents — but migration 000121 made
// (business_id, document_number) unique,
// so the second branch's first invoice
// could never insert (the F8.3 numbering
// proof caught it). The uniqueness is now
// per branch. A null branch keeps its own
// business-level sequence (the service
// allocates it sequentially), so the index
// is the backstop, not the allocator.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_invoices', function (Blueprint $table) {
            $table->dropUnique('sales_invoices_number_unique');
            $table->unique(['business_id', 'branch_id', 'document_number'], 'sales_inv_branch_number_unique');
        });
    }

    public function down(): void
    {
        Schema::table('sales_invoices', function (Blueprint $table) {
            $table->dropUnique('sales_inv_branch_number_unique');
            $table->unique(['business_id', 'document_number'], 'sales_invoices_number_unique');
        });
    }
};
