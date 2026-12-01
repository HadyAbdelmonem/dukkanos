<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Member ↔ role assignments with scopes (F2.4). A NULL scope id
     * means "all of that dimension in this business"; a set id
     * restricts the assignment to that branch / warehouse /
     * cash account (see PermissionService).
     *
     * `warehouse_id` and `cash_account_id` have NO foreign key yet:
     * the `warehouses` table arrives in F6 and `cash_accounts` in
     * Phase 5 — those phases add the FKs. The ids are still
     * meaningful now: the scope check matches on the id alone.
     */
    public function up(): void
    {
        Schema::create('member_roles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_member_id')->constrained('business_members')->cascadeOnDelete();
            $table->foreignId('role_id')->constrained('roles')->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->unsignedBigInteger('warehouse_id')->nullable();
            $table->unsignedBigInteger('cash_account_id')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('member_roles');
    }
};
