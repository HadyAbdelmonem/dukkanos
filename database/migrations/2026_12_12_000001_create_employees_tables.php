<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Employees and their money movements (HR, Dec 2026).
 *
 * Tenant isolation is enforced by the database, not only by the
 * controllers: every child row carries a composite foreign key
 * (business_id, employee_id) -> employees (business_id, id), so a row
 * can never point at an employee of another business. Child rows
 * restrict employee deletion — payroll history is archived
 * (softDeletes on employees), never cascaded away.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('employees')) {
            Schema::create('employees', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('business_id')->constrained()->cascadeOnDelete();
                $table->string('code');
                $table->string('name');
                $table->string('phone')->nullable();
                $table->string('national_id')->nullable();
                $table->string('address')->nullable();
                $table->string('job_title')->nullable();
                $table->date('hire_date')->nullable();
                $table->decimal('salary', 18, 4)->default(0);
                $table->enum('salary_cycle', ['monthly', 'weekly', 'daily'])->default('monthly');
                $table->enum('status', ['active', 'inactive'])->default('active');
                $table->text('notes')->nullable();
                $table->softDeletes();
                $table->timestamps();

                $table->unique(['business_id', 'code']);
                // One person, one record per business. NULL national
                // ids stay distinct on MySQL and SQLite alike.
                $table->unique(['business_id', 'national_id']);
                // Target of the composite foreign keys below.
                $table->unique(['business_id', 'id']);
                $table->index(['business_id', 'status']);
            });
        }

        if (! Schema::hasTable('employee_transactions')) {
            Schema::create('employee_transactions', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('business_id')->constrained()->cascadeOnDelete();
                $table->unsignedBigInteger('employee_id');
                $table->enum('type', ['advance', 'deduction', 'bonus', 'payment', 'insurance', 'tax']);
                $table->date('transaction_date');
                $table->decimal('amount', 18, 4);
                $table->string('period', 7)->nullable();
                $table->text('notes')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->foreign(['business_id', 'employee_id'])
                    ->references(['business_id', 'id'])
                    ->on('employees')
                    ->restrictOnDelete();
                $table->index(['business_id', 'employee_id', 'transaction_date'], 'emp_txn_biz_emp_date_idx');
                $table->index(['business_id', 'type', 'period'], 'emp_txn_biz_type_period_idx');
            });
        }

        // MySQL-only check constraints (SQLite has no ADD CHECK; the
        // validation layer enforces the same rules there).
        if (DB::connection()->getDriverName() === 'mysql') {
            $this->addCheck('employees', 'employees_salary_nonnegative', 'salary >= 0');
            $this->addCheck('employee_transactions', 'employee_transactions_amount_positive', 'amount > 0');
            $this->addCheck('employee_transactions', 'employee_transactions_period_valid', 'period IS NULL OR (LENGTH(period) = 7 AND SUBSTRING(period, 5, 1) = \'-\' AND CAST(SUBSTRING(period, 6, 2) AS UNSIGNED) BETWEEN 1 AND 12)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_transactions');
        Schema::dropIfExists('employees');
    }

    /** Add a MySQL check constraint once; re-runs stay harmless. */
    private function addCheck(string $table, string $name, string $expression): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            return;
        }

        $exists = DB::table('information_schema.TABLE_CONSTRAINTS')
            ->where('CONSTRAINT_SCHEMA', DB::connection()->getDatabaseName())
            ->where('TABLE_NAME', $table)
            ->where('CONSTRAINT_NAME', $name)
            ->exists();

        if (! $exists) {
            DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$name} CHECK ({$expression})");
        }
    }
};
