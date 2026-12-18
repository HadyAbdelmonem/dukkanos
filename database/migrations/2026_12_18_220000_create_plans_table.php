<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Plans and the employee limit (18 Dec 2026).
 *
 * A plan is console data, never code: the platform owner adds a tier
 * from the console and assigns it to a shop. `max_branches` and
 * `max_employees` are NULL when the plan sets no limit; the owner does
 * not count towards `max_employees`. `monthly_price` is the number the
 * owner typed — the app never computes, charges or invoices it.
 *
 * `businesses.plan_id` NULL means "no plan assigned": those shops keep
 * unlimited seats, so nothing that worked before this migration breaks.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plans', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 100);
            $table->unsignedInteger('max_branches')->nullable();
            $table->unsignedInteger('max_employees')->nullable();
            $table->decimal('monthly_price', 10, 2)->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::table('businesses', function (Blueprint $table): void {
            $table->unsignedBigInteger('plan_id')->nullable()->index();
        });

        // The two tiers Hady priced on 18 Dec 2026, against Egyptian
        // competitors: the base tier (one branch, five employees
        // excluding the owner, 350 EGP a month) and the branches tier
        // (up to three branches, fifteen employees, 700 EGP a month).
        // Every number stays editable from the console.
        DB::table('plans')->insert([
            [
                'name' => 'الباقة الأساسية',
                'max_branches' => 1,
                'max_employees' => 5,
                'monthly_price' => 350.00,
                'is_active' => true,
                'sort_order' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'name' => 'باقة الفروع',
                'max_branches' => 3,
                'max_employees' => 15,
                'monthly_price' => 700.00,
                'is_active' => true,
                'sort_order' => 2,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
    }

    public function down(): void
    {
        Schema::table('businesses', function (Blueprint $table): void {
            $table->dropIndex(['plan_id']);
            $table->dropColumn('plan_id');
        });

        Schema::dropIfExists('plans');
    }
};
