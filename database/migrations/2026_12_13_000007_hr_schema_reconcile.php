<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Reconciles databases that ran the original HR migrations
 * (2026_12_12_000001..000007) before those files were rewritten
 * in place on the redesign branch. Editing a migration that has
 * already run never re-executes it, so live databases missed
 * employees.deleted_at (payroll 500: SoftDeletes filters on it)
 * and payroll_runs.closed_by / journal_entry_id. Every step is
 * guarded, so fresh databases (which already have the columns)
 * and re-runs are harmless.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('employees') && ! Schema::hasColumn('employees', 'deleted_at')) {
            Schema::table('employees', function (Blueprint $table): void {
                $table->softDeletes();
            });
        }

        if (Schema::hasTable('payroll_runs')) {
            if (! Schema::hasColumn('payroll_runs', 'closed_by')) {
                Schema::table('payroll_runs', function (Blueprint $table): void {
                    $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
                });
            }
            if (! Schema::hasColumn('payroll_runs', 'journal_entry_id')) {
                Schema::table('payroll_runs', function (Blueprint $table): void {
                    $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
                });
            }
        }

        // Composite-key targets / uniqueness the rewrite added.
        // Skipped when existing data would violate them; the
        // application-level checks still apply.
        if (Schema::hasTable('employees')) {
            $this->addUniqueIfClean('employees', ['business_id', 'id'], 'employees_business_id_id_unique');
            $duplicates = DB::table('employees')
                ->whereNotNull('national_id')
                ->groupBy('business_id', 'national_id')
                ->havingRaw('COUNT(*) > 1')
                ->exists();
            if (! $duplicates) {
                $this->addUniqueIfClean('employees', ['business_id', 'national_id'], 'employees_business_id_national_id_unique');
            }
        }
    }

    public function down(): void
    {
        // Intentionally empty: these columns belong to the HR
        // schema; dropping them would re-break live databases.
    }

    /** @param list<string> $columns */
    private function addUniqueIfClean(string $table, array $columns, string $index): void
    {
        $exists = collect(Schema::getIndexes($table))
            ->contains(fn (array $i): bool => ($i['name'] ?? null) === $index);
        if (! $exists) {
            Schema::table($table, function (Blueprint $blueprint) use ($columns, $index): void {
                $blueprint->unique($columns, $index);
            });
        }
    }
};
