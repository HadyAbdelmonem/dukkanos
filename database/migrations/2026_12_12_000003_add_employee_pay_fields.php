<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pay fields the owner fills himself (HR, Dec 2026).
 *
 * The owner's rule: nothing is assumed. Insurance, tax and leave days
 * are numbers he enters per employee; the law's figures are only shown
 * beside the field as a reference.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table): void {
            $table->decimal('insurance_amount', 18, 4)->default(0)->after('salary');
            $table->unsignedInteger('leave_days_per_year')->default(0)->after('insurance_amount');
        });

        Schema::table('payslips', function (Blueprint $table): void {
            // Both were derived from the law before; now they are the
            // amounts the owner typed, zero meaning nothing applied.
            $table->boolean('insurance_from_employee')->default(true)->after('insurance_employer');
        });
    }

    public function down(): void
    {
        Schema::table('payslips', function (Blueprint $table): void {
            $table->dropColumn('insurance_from_employee');
        });

        Schema::table('employees', function (Blueprint $table): void {
            $table->dropColumn(['insurance_amount', 'leave_days_per_year']);
        });
    }
};
