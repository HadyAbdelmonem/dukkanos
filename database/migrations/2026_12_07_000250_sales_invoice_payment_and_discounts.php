<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Sales-invoice payment types, per-line / per-invoice discounts and
// unit-price overrides, plus the business default customer credit
// limit. Also backfills the `sales.edit_price` permission (see
// RoleTemplates) for businesses created before this migration:
// owner + manager roles only — never cashier.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_invoices', function (Blueprint $table): void {
            $table->string('payment_type', 20)->default('cash')->after('status');
            $table->decimal('paid_amount', 18, 4)->default(0)->after('payment_type');
            $table->string('invoice_discount_type', 20)->nullable()->after('discount_amount');
            $table->decimal('invoice_discount_value', 18, 4)->nullable()->after('invoice_discount_type');
        });

        Schema::table('sales_invoice_lines', function (Blueprint $table): void {
            $table->string('discount_type', 20)->default('percent')->after('discount_percent');
            $table->decimal('unit_price_override', 18, 4)->nullable()->after('unit_price');
        });

        Schema::table('business_settings', function (Blueprint $table): void {
            $table->decimal('default_customer_credit_limit', 18, 4)->default(50000)->after('overdue_block_threshold');
        });

        $now = now();

        DB::table('permissions')->updateOrInsert(
            ['name' => 'sales.edit_price'],
            ['scope' => 'tenant', 'description' => 'Edit a sale line unit price (override the price list) (enforced at F8.2).', 'created_at' => $now, 'updated_at' => $now],
        );
        $permissionId = (int) DB::table('permissions')->where('name', 'sales.edit_price')->value('id');

        $roles = DB::table('roles')->select('id', 'template')->get();
        foreach ($roles as $role) {
            if (! in_array($role->template, ['owner', 'manager'], true)) {
                continue;
            }

            DB::table('role_permissions')->updateOrInsert(
                ['role_id' => $role->id, 'permission_id' => $permissionId],
                ['created_at' => $now, 'updated_at' => $now],
            );
        }
    }

    public function down(): void
    {
        Schema::table('sales_invoices', function (Blueprint $table): void {
            $table->dropColumn(['payment_type', 'paid_amount', 'invoice_discount_type', 'invoice_discount_value']);
        });

        Schema::table('sales_invoice_lines', function (Blueprint $table): void {
            $table->dropColumn(['discount_type', 'unit_price_override']);
        });

        Schema::table('business_settings', function (Blueprint $table): void {
            $table->dropColumn('default_customer_credit_limit');
        });

        $id = DB::table('permissions')->where('name', 'sales.edit_price')->value('id');

        if ($id !== null) {
            DB::table('role_permissions')->where('permission_id', $id)->delete();
            DB::table('permissions')->where('id', $id)->delete();
        }
    }
};
