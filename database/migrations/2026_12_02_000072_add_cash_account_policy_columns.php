<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// F5.4 master-data columns on the F2.9
// cash_accounts table: the reconciliation
// policy (read by F5.9), the overdraft
// policy (disallow by default, E5.13), and
// the allowed payment methods (the method
// registry itself is F5.5's; the entries
// are method keys validated as strings
// here and against the registry in F5.5).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cash_accounts', function (Blueprint $table) {
            $table->string('reconciliation_policy', 16)->default('none');
            $table->boolean('overdraft_allowed')->default(false);
            $table->json('allowed_methods')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('cash_accounts', function (Blueprint $table) {
            $table->dropColumn(['reconciliation_policy', 'overdraft_allowed', 'allowed_methods']);
        });
    }
};
