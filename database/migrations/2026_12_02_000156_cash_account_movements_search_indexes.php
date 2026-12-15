<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// F9.1: the global transaction search reads cash_account_movements
// by reference, source number, date, creator and counterparty —
// the ledger's own indexes cover the movement number and the
// (business, account, id) ledger walk, these cover the search.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cash_account_movements', function (Blueprint $table) {
            $table->index('external_reference', 'cash_movements_ref_idx');
            $table->index('source_number', 'cash_movements_srcnum_idx');
            $table->index('transaction_at', 'cash_movements_txn_at_idx');
            $table->index('created_by', 'cash_movements_created_idx');
            $table->index(['counterparty_type', 'counterparty_id'], 'cash_movements_party_idx');
        });
    }

    public function down(): void
    {
        Schema::table('cash_account_movements', function (Blueprint $table) {
            $table->dropIndex('cash_movements_ref_idx');
            $table->dropIndex('cash_movements_srcnum_idx');
            $table->dropIndex('cash_movements_txn_at_idx');
            $table->dropIndex('cash_movements_created_idx');
            $table->dropIndex('cash_movements_party_idx');
        });
    }
};
