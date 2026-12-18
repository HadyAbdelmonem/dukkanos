<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Missing indexes found in the 18 Dec 2026 performance audit.
 *
 * 1. journal_entry_lines (journal_entry_id) — the table's only index was
 *    (gl_account_id), so reading one entry's lines (invoice detail, journal
 *    view, reversal, reconciliation) was `SCAN journal_entry_lines`:
 *    50 ms per read at 2M lines on a warm SSD, seconds on the free plan.
 * 2. sales_invoices (business_id, id) — the invoice list is
 *    `where business_id = ? order by id desc limit 15`; without `id` in the
 *    index SQLite sorted the shop's whole invoice set into a temp b-tree on
 *    every page (35 ms per page at 100k invoices, growing linearly).
 * 3. member_roles (business_member_id) — the table had no index at all and
 *    `PermissionService::userCan()` queries it by that column on every
 *    authorization check (`SCAN member_roles`, several times per request).
 * 4. sales_return_lines (sales_return_id) — same class as (1) for returns.
 *
 * Plain indexes: no data moves and no query text changes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('journal_entry_lines', function (Blueprint $table): void {
            $table->index('journal_entry_id', 'journal_entry_lines_journal_entry_id_index');
        });

        Schema::table('sales_invoices', function (Blueprint $table): void {
            $table->index(['business_id', 'id'], 'sales_invoices_business_id_id_index');
        });

        Schema::table('member_roles', function (Blueprint $table): void {
            $table->index('business_member_id', 'member_roles_business_member_id_index');
        });

        Schema::table('sales_return_lines', function (Blueprint $table): void {
            $table->index('sales_return_id', 'sales_return_lines_sales_return_id_index');
        });
    }

    public function down(): void
    {
        Schema::table('journal_entry_lines', function (Blueprint $table): void {
            $table->dropIndex('journal_entry_lines_journal_entry_id_index');
        });

        Schema::table('sales_invoices', function (Blueprint $table): void {
            $table->dropIndex('sales_invoices_business_id_id_index');
        });

        Schema::table('member_roles', function (Blueprint $table): void {
            $table->dropIndex('member_roles_business_member_id_index');
        });

        Schema::table('sales_return_lines', function (Blueprint $table): void {
            $table->dropIndex('sales_return_lines_sales_return_id_index');
        });
    }
};
