<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Aligns databases that ran the original HR migrations with a
 * fresh migrate (49 schema differences): column types/default,
 * missing indexes, composite tenant foreign keys, and RESTRICT
 * delete rules. Guarded throughout; data is checked before any
 * foreign key is added and violating rows abort the migration
 * instead of being deleted. On SQLite, changing a delete rule
 * or adding a foreign key requires rebuilding the table, done
 * here with row-count verification per table.
 */
return new class extends Migration
{
    /** @var array<string, list<array{0: list<string>, 1: string, 2: list<string>}>> */
    private array $composite = [
        'attendance_records' => [
            [['business_id', 'employee_id'], 'employees', ['business_id', 'id']],
        ],
        'employee_transactions' => [
            [['business_id', 'employee_id'], 'employees', ['business_id', 'id']],
            [['business_id', 'payroll_run_id'], 'payroll_runs', ['business_id', 'id']],
        ],
        'leave_requests' => [
            [['business_id', 'employee_id'], 'employees', ['business_id', 'id']],
        ],
        'payslips' => [
            [['business_id', 'employee_id'], 'employees', ['business_id', 'id']],
            [['business_id', 'payroll_run_id'], 'payroll_runs', ['business_id', 'id']],
            [['business_id', 'period'], 'payroll_runs', ['business_id', 'period']],
        ],
    ];

    public function up(): void
    {
        $this->alignColumns();
        $this->alignIndexes();
        $this->assertDataClean();

        if (DB::connection()->getDriverName() === 'sqlite') {
            foreach (array_keys($this->composite) as $table) {
                $this->rebuildSqliteTable($table);
            }
        } else {
            $this->addCompositeKeys();
            $this->restrictDeleteRulesMysql();
        }
    }

    public function down(): void
    {
        // Intentionally empty: alignment only.
    }

    private function alignColumns(): void
    {
        if (Schema::hasTable('employees')) {
            foreach (['leave_days_per_year', 'leave_days_per_month'] as $column) {
                if (Schema::hasColumn('employees', $column)) {
                    Schema::table('employees', function (Blueprint $table) use ($column): void {
                        $table->decimal($column, 8, 2)->default(0)->change();
                    });
                }
            }
        }
        if (Schema::hasColumn('payslips', 'insurance_from_employee')) {
            Schema::table('payslips', function (Blueprint $table): void {
                $table->boolean('insurance_from_employee')->default(false)->change();
            });
        }
        if (Schema::hasTable('attendance_records')) {
            foreach (['check_in', 'check_out'] as $column) {
                if (Schema::hasColumn('attendance_records', $column)) {
                    Schema::table('attendance_records', function (Blueprint $table) use ($column): void {
                        $table->time($column)->nullable()->change();
                    });
                }
            }
        }
    }

    private function alignIndexes(): void
    {
        $indexes = [
            'attendance_records' => [[['business_id', 'date', 'status'], 'attendance_biz_date_status_idx', false]],
            'employee_transactions' => [
                [['business_id', 'type', 'period'], 'emp_txn_biz_type_period_idx', false],
                [['payroll_run_id'], 'employee_transactions_payroll_run_id_index', false],
            ],
            'leave_requests' => [[['business_id', 'start_date', 'end_date'], 'leave_req_biz_dates_idx', false]],
            'payroll_runs' => [
                [['business_id', 'status', 'period'], 'payroll_runs_biz_status_idx', false],
                [['business_id', 'id'], 'payroll_runs_business_id_id_unique', true],
                [['business_id', 'id', 'period'], 'payroll_runs_business_id_id_period_unique', true],
            ],
        ];

        foreach ($indexes as $table => $definitions) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            $existing = collect(Schema::getIndexes($table))->keyBy('name');
            foreach ($definitions as [$columns, $name, $unique]) {
                if (! $existing->has($name)) {
                    Schema::table($table, function (Blueprint $blueprint) use ($columns, $name, $unique): void {
                        $unique ? $blueprint->unique($columns, $name) : $blueprint->index($columns, $name);
                    });
                }
            }
        }

        if (Schema::hasTable('attendance_records')
            && collect(Schema::getIndexes('attendance_records'))->keyBy('name')->has('attendance_records_business_id_date_index')) {
            Schema::table('attendance_records', function (Blueprint $table): void {
                $table->dropIndex('attendance_records_business_id_date_index');
            });
        }
    }

    private function assertDataClean(): void
    {
        foreach ($this->composite as $table => $keys) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            foreach ($keys as [$columns, $parent, $parentColumns]) {
                $violations = DB::table($table)
                    ->whereNotNull($columns[1] === 'period' ? 'period' : $columns[1])
                    ->whereNotExists(function ($query) use ($table, $columns, $parent, $parentColumns): void {
                        $query->select(DB::raw(1))->from($parent);
                        foreach ($columns as $i => $column) {
                            $query->whereColumn("{$parent}.{$parentColumns[$i]}", "{$table}.{$column}");
                        }
                    })
                    ->count();
                if ($violations > 0) {
                    throw new RuntimeException(
                        "HR schema align aborted: {$violations} row(s) in {$table} violate composite key to {$parent}; decide with the owner, do not delete."
                    );
                }
            }
        }
    }

    private function rebuildSqliteTable(string $table): void
    {
        if (! Schema::hasTable($table)) {
            return;
        }

        $row = DB::selectOne("select sql from sqlite_master where type='table' and name=?", [$table]);
        if ($row === null || ! is_string($row->sql)) {
            return;
        }
        $sql = $row->sql;

        $needsRuleChange = preg_match('/references "(?:employees|payroll_runs)"\("[^"]+"\) on delete (?:cascade|set null)/i', $sql) === 1;
        $missingComposite = false;
        foreach ($this->composite[$table] as [$columns, $parent, $parentColumns]) {
            if (! str_contains($sql, 'foreign key("'.implode('", "', $columns).'")')) {
                $missingComposite = true;
            }
        }
        if (! $needsRuleChange && ! $missingComposite) {
            return;
        }

        $target = preg_replace(
            '/(references "(?:employees|payroll_runs)"\("[^"]+"\) on delete )(?:cascade|set null)/i',
            '$1restrict',
            $sql
        ) ?? $sql;

        foreach ($this->composite[$table] as [$columns, $parent, $parentColumns]) {
            if (! str_contains($target, 'foreign key("'.implode('", "', $columns).'")')) {
                $clause = ', foreign key("'.implode('", "', $columns).'") references "'.$parent.'"("'.implode('", "', $parentColumns).'") on delete restrict';
                $target = preg_replace('/\)\s*$/', $clause.')', trim($target)) ?? $target;
            }
        }

        $rebuild = $table.'__rebuild';
        $target = preg_replace('/^create table "'.$table.'"/i', 'create table "'.$rebuild.'"', $target) ?? $target;

        $indexes = DB::select("select sql from sqlite_master where type='index' and tbl_name=? and sql is not null", [$table]);
        $before = DB::table($table)->count();

        DB::statement('PRAGMA foreign_keys=OFF');
        try {
            DB::statement("DROP TABLE IF EXISTS \"{$rebuild}\"");
            DB::statement($target);
            $columns = implode(', ', array_map(fn (string $c): string => '"'.$c.'"', Schema::getColumnListing($table)));
            DB::statement("INSERT INTO \"{$rebuild}\" ({$columns}) SELECT {$columns} FROM \"{$table}\"");
            $after = DB::table($rebuild)->count();
            if ($after !== $before) {
                throw new RuntimeException("HR rebuild row count mismatch on {$table}: {$before} -> {$after}");
            }
            DB::statement("DROP TABLE \"{$table}\"");
            DB::statement("ALTER TABLE \"{$rebuild}\" RENAME TO \"{$table}\"");
            foreach ($indexes as $index) {
                if (is_string($index->sql)) {
                    DB::statement(str_replace('CREATE INDEX', 'CREATE INDEX IF NOT EXISTS', str_replace('CREATE UNIQUE INDEX', 'CREATE UNIQUE INDEX IF NOT EXISTS', $index->sql)));
                }
            }
        } finally {
            DB::statement('PRAGMA foreign_keys=ON');
        }
    }

    private function addCompositeKeys(): void
    {
        foreach ($this->composite as $table => $keys) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            foreach ($keys as [$columns, $parent, $parentColumns]) {
                $already = collect(Schema::getForeignKeys($table))->contains(
                    fn (array $fk): bool => $fk['columns'] === $columns
                        && $fk['foreign_table'] === $parent
                        && $fk['foreign_columns'] === $parentColumns
                );
                if (! $already) {
                    Schema::table($table, function (Blueprint $blueprint) use ($columns, $parent, $parentColumns): void {
                        $blueprint->foreign($columns)->references($parentColumns)->on($parent)->restrictOnDelete();
                    });
                }
            }
        }
    }

    private function restrictDeleteRulesMysql(): void
    {
        foreach (array_keys($this->composite) as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            foreach (Schema::getForeignKeys($table) as $fk) {
                $single = count($fk['columns']) === 1
                    && in_array($fk['foreign_table'], ['employees', 'payroll_runs'], true)
                    && strtolower((string) ($fk['on_delete'] ?? '')) !== 'restrict';
                if ($single && isset($fk['name'])) {
                    Schema::table($table, function (Blueprint $blueprint) use ($fk): void {
                        $blueprint->dropForeign($fk['name']);
                    });
                    Schema::table($table, function (Blueprint $blueprint) use ($fk): void {
                        $blueprint->foreign($fk['columns'])->references($fk['foreign_columns'])
                            ->on($fk['foreign_table'])->restrictOnDelete();
                    });
                }
            }
        }
    }
};
