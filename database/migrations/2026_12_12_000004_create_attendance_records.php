<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Attendance (HR, Dec 2026).
 *
 * One row per employee per day, written by the owner from the daily
 * sheet. Nothing here is inferred: a day with no row is simply a day
 * nobody recorded. The absent rows are counted per month and offered
 * beside the payslip's absence field as a hint, never applied.
 *
 * Times are real TIME columns (validated HH:MM in the controller);
 * check-out before check-in is refused there — overnight shifts are
 * not represented yet. The composite foreign key keeps a row from
 * pointing at another business's employee, and restricts employee
 * deletion while attendance history exists.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('attendance_records')) {
            Schema::create('attendance_records', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('business_id')->constrained()->cascadeOnDelete();
                $table->unsignedBigInteger('employee_id');
                $table->date('date');
                $table->enum('status', ['present', 'absent', 'leave', 'rest']);
                $table->time('check_in')->nullable();
                $table->time('check_out')->nullable();
                $table->text('notes')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->foreign(['business_id', 'employee_id'])
                    ->references(['business_id', 'id'])
                    ->on('employees')
                    ->restrictOnDelete();
                $table->unique(['employee_id', 'date']);
                $table->index(['business_id', 'date', 'status'], 'attendance_biz_date_status_idx');
            });
        }

        if (DB::connection()->getDriverName() === 'mysql') {
            $this->addCheck('attendance_records', 'attendance_records_time_order', 'check_in IS NULL OR check_out IS NULL OR check_out >= check_in');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_records');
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
