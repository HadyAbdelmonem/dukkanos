<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * F10.5 (found by AlertTest): `supplier_rmas.document_number`
 * and `supplier_credits.document_number` were globally
 * unique, while their numbers are generated per business
 * (DocumentNumberService, RMA-/CRN- sequences restart at
 * 0001 for every business). Two different businesses could
 * never each hold their first RMA or credit note — the
 * second insert died on the unique constraint. The same
 * defect class as the F8.3 sales-invoice collision, fixed
 * the same way (migration 000126): scope the unique to
 * (business_id, document_number).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('supplier_rmas', function (Blueprint $table): void {
            $table->dropUnique('supplier_rmas_document_number_unique');
            $table->unique(['business_id', 'document_number'], 'supplier_rmas_business_number_unique');
        });

        Schema::table('supplier_credits', function (Blueprint $table): void {
            $table->dropUnique('supplier_credits_document_number_unique');
            $table->unique(['business_id', 'document_number'], 'supplier_credits_business_number_unique');
        });
    }

    public function down(): void
    {
        Schema::table('supplier_rmas', function (Blueprint $table): void {
            $table->dropUnique('supplier_rmas_business_number_unique');
            $table->unique('document_number');
        });

        Schema::table('supplier_credits', function (Blueprint $table): void {
            $table->dropUnique('supplier_credits_business_number_unique');
            $table->unique('document_number');
        });
    }
};
