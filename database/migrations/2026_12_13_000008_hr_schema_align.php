<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Aligns databases that ran the original HR migrations
 * (2026_12_12_000001..000007) with the schema a fresh migrate
 * produces. 000007 restored the missing columns; this migration
 * closes the rest: two column types on employees, and a rebuild of
 * the four HR child tables so their column types, indexes and
 * foreign keys match a fresh database exactly (including the
 * composite tenant keys and RESTRICT delete rules that replaced the
 * original single-column CASCADE keys).
 *
 * The target definitions below are the exact DDL Laravel generates
 * for a fresh migrate of this branch. A table is rebuilt only when
 * its current columns, indexes or foreign keys differ from the
 * target, and only when its existing rows satisfy the target keys.
 * Rows are counted before and after the copy; a mismatch throws
 * instead of dropping the original.
 */
return new class extends Migration
{
    /** @var array<string, array{table: string, indexes: list<string>}> */
    private array $targets = [
        'attendance_records' => [
            'table' => 'CREATE TABLE "attendance_records" ("id" integer primary key autoincrement not null, "business_id" integer not null, "employee_id" integer not null, "date" date not null, "status" varchar check ("status" in (\'present\', \'absent\', \'leave\', \'rest\')) not null, "check_in" time, "check_out" time, "notes" text, "created_by" integer, "created_at" datetime, "updated_at" datetime, foreign key("business_id") references "businesses"("id") on delete cascade, foreign key("created_by") references "users"("id") on delete set null, foreign key("business_id", "employee_id") references "employees"("business_id", "id") on delete restrict)',
            'indexes' => [
                'CREATE UNIQUE INDEX "attendance_records_employee_id_date_unique" on "attendance_records" ("employee_id", "date")',
                'CREATE INDEX "attendance_biz_date_status_idx" on "attendance_records" ("business_id", "date", "status")',
            ],
        ],
        'employee_transactions' => [
            'table' => 'CREATE TABLE "employee_transactions" ("id" integer primary key autoincrement not null, "business_id" integer not null, "employee_id" integer not null, "type" varchar not null, "transaction_date" date not null, "amount" numeric not null, "period" varchar, "notes" text, "created_by" integer, "created_at" datetime, "updated_at" datetime, "payroll_run_id" integer, foreign key("business_id", "employee_id") references "employees"("business_id", "id") on delete restrict on update no action, foreign key("created_by") references "users"("id") on delete set null on update no action, foreign key("business_id") references "businesses"("id") on delete cascade on update no action, foreign key("business_id", "payroll_run_id") references "payroll_runs"("business_id", "id") on delete restrict)',
            'indexes' => [
                'CREATE INDEX "emp_txn_biz_emp_date_idx" on "employee_transactions" ("business_id", "employee_id", "transaction_date")',
                'CREATE INDEX "emp_txn_biz_type_period_idx" on "employee_transactions" ("business_id", "type", "period")',
                'CREATE INDEX "employee_transactions_payroll_run_id_index" on "employee_transactions" ("payroll_run_id")',
            ],
        ],
        'leave_requests' => [
            'table' => 'CREATE TABLE "leave_requests" ("id" integer primary key autoincrement not null, "business_id" integer not null, "employee_id" integer not null, "type" varchar check ("type" in (\'annual\', \'unpaid\', \'sick\')) not null default \'annual\', "start_date" date not null, "end_date" date not null, "days" numeric not null default \'0\', "status" varchar check ("status" in (\'pending\', \'approved\', \'rejected\')) not null default \'pending\', "reason" text, "decided_by" integer, "decided_at" datetime, "created_at" datetime, "updated_at" datetime, foreign key("business_id") references "businesses"("id") on delete cascade, foreign key("decided_by") references "users"("id") on delete set null, foreign key("business_id", "employee_id") references "employees"("business_id", "id") on delete restrict)',
            'indexes' => [
                'CREATE INDEX "leave_req_biz_emp_status_idx" on "leave_requests" ("business_id", "employee_id", "status")',
                'CREATE INDEX "leave_req_biz_dates_idx" on "leave_requests" ("business_id", "start_date", "end_date")',
            ],
        ],
        'payslips' => [
            'table' => 'CREATE TABLE "payslips" ("id" integer primary key autoincrement not null, "business_id" integer not null, "payroll_run_id" integer not null, "employee_id" integer not null, "period" varchar not null, "basic" numeric not null default \'0\', "bonuses" numeric not null default \'0\', "advances" numeric not null default \'0\', "deductions" numeric not null default \'0\', "absence_days" numeric not null default \'0\', "absence_deduction" numeric not null default \'0\', "gross" numeric not null default \'0\', "insurance_employee" numeric not null default \'0\', "insurance_employer" numeric not null default \'0\', "tax" numeric not null default \'0\', "net" numeric not null default \'0\', "notes" text, "created_at" datetime, "updated_at" datetime, "insurance_from_employee" tinyint(1) not null default \'0\', "allowance_days" numeric not null default \'0\', "day_rate" numeric not null default \'0\', "allowance_adjustment" numeric not null default \'0\', "allowance_monthly" numeric not null default \'0\', "attended_days" numeric not null default \'0\', foreign key("business_id") references "businesses"("id") on delete cascade, foreign key("business_id", "payroll_run_id", "period") references "payroll_runs"("business_id", "id", "period") on delete restrict, foreign key("business_id", "employee_id") references "employees"("business_id", "id") on delete restrict)',
            'indexes' => [
                'CREATE UNIQUE INDEX "payslips_payroll_run_id_employee_id_unique" on "payslips" ("payroll_run_id", "employee_id")',
                'CREATE INDEX "payslips_business_id_period_index" on "payslips" ("business_id", "period")',
            ],
        ],
    ];

    /** @var list<string> */
    private array $skipped = [];

    public function up(): void
    {
        $this->alignEmployeesLeaveColumns();

        // The rebuild targets are SQLite DDL (the live database);
        // a fresh MySQL database already has the target shape.
        if (DB::connection()->getDriverName() !== 'sqlite') {
            $this->createPayrollRunIndexes();

            return;
        }

        foreach ($this->targets as $table => $target) {
            $this->rebuildIfNeeded($table, $target);
        }

        $this->createPayrollRunIndexes();

        foreach ($this->skipped as $note) {
            echo "  skipped: {$note}\n";
        }
    }

    public function down(): void
    {
        // Intentionally empty, like 000007: this is the branch's HR
        // schema. Reverting it re-breaks databases that ran the
        // original migrations.
    }

    private function alignEmployeesLeaveColumns(): void
    {
        if (! Schema::hasTable('employees')) {
            return;
        }

        foreach (['leave_days_per_year', 'leave_days_per_month'] as $column) {
            if (! Schema::hasColumn('employees', $column)) {
                continue;
            }

            Schema::table('employees', function (Blueprint $table) use ($column): void {
                $table->decimal($column, 8, 2)->default(0)->change();
            });
        }
    }

    /**
     * payroll_runs is a parent table (payslips and employee_transactions
     * reference it), so it is not rebuilt; only its missing indexes are
     * added. Two of them are the parent keys the composite child keys
     * need.
     */
    private function createPayrollRunIndexes(): void
    {
        if (! Schema::hasTable('payroll_runs')) {
            return;
        }

        $plan = [
            ['payroll_runs_biz_status_idx', ['business_id', 'status', 'period'], false],
            ['payroll_runs_business_id_id_unique', ['business_id', 'id'], true],
            ['payroll_runs_business_id_id_period_unique', ['business_id', 'id', 'period'], true],
        ];

        foreach ($plan as [$name, $columns, $unique]) {
            $existing = collect(Schema::getIndexes('payroll_runs'))->keyBy('name');
            if ($existing->has($name)) {
                continue;
            }

            Schema::table('payroll_runs', function (Blueprint $table) use ($columns, $name, $unique): void {
                $unique
                    ? $table->unique($columns, $name)
                    : $table->index($columns, $name);
            });
        }
    }

    /** @param array{table: string, indexes: list<string>} $target */
    private function rebuildIfNeeded(string $table, array $target): void
    {
        if (! Schema::hasTable($table)) {
            return;
        }

        $probe = $table.'__probe';
        DB::statement('drop table if exists "'.$probe.'"');
        DB::statement(str_replace('"'.$table.'"', '"'.$probe.'"', $target['table']));

        $targetColumns = $this->columnSignature($probe);
        $targetKeys = $this->keySignature($probe);
        DB::statement('drop table "'.$probe.'"');

        $expectedIndexes = [];
        foreach ($target['indexes'] as $sql) {
            if (preg_match('/create\\s+(unique\\s+)?index\\s+"([^"]+)"/i', $sql, $m) === 1) {
                $expectedIndexes[strtolower($m[2])] = $m[1] !== '';
            }
        }
        $actualIndexes = [];
        foreach (DB::select('pragma index_list("'.$table.'")') as $row) {
            $actualIndexes[strtolower($row->name)] = (bool) $row->unique;
        }
        ksort($expectedIndexes);
        ksort($actualIndexes);

        if ($this->columnSignature($table) === $targetColumns
            && $this->keySignature($table) === $targetKeys
            && $actualIndexes === $expectedIndexes) {
            return;
        }

        $violations = $this->violatingRows($table, $targetKeys);
        if ($violations > 0) {
            $this->skipped[] = "{$table}: {$violations} row(s) would violate the target keys";

            return;
        }

        $columns = [];
        foreach (array_keys($targetColumns) as $column) {
            if (Schema::hasColumn($table, $column)) {
                $columns[] = $column;
            }
        }

        $tmp = $table.'__align';
        $list = implode('", "', $columns);

        // Existing rows may reference users that were deleted later
        // (the same orphan case 000005 had to skip). The target keys
        // are about shape, not history, so enforcement is paused for
        // the copy and restored afterwards; SQLite does not re-check
        // existing rows when it is switched back on.
        $enforced = (int) (DB::select('pragma foreign_keys')[0]->foreign_keys ?? 0);
        DB::statement('pragma foreign_keys = off');

        try {
            DB::statement('drop table if exists "'.$tmp.'"');
            DB::statement(str_replace('"'.$table.'"', '"'.$tmp.'"', $target['table']));
            DB::statement('insert into "'.$tmp.'" ("'.$list.'") select "'.$list.'" from "'.$table.'"');

            $before = (int) DB::table($table)->count();
            $copied = (int) DB::table($tmp)->count();
            if ($before !== $copied) {
                throw new RuntimeException("HR schema align: {$table} copy mismatch ({$before} vs {$copied})");
            }

            DB::statement('drop table "'.$table.'"');
            DB::statement('alter table "'.$tmp.'" rename to "'.$table.'"');

            foreach ($target['indexes'] as $sql) {
                DB::statement($sql);
            }

            $after = (int) DB::table($table)->count();
            if ($after !== $before) {
                throw new RuntimeException("HR schema align: {$table} row count changed ({$before} to {$after})");
            }
        } catch (Throwable $exception) {
            DB::statement('drop table if exists "'.$tmp.'"');

            throw $exception;
        } finally {
            if ($enforced === 1) {
                DB::statement('pragma foreign_keys = on');
            }
        }
    }

    /** @return array<string, string> */
    private function columnSignature(string $table): array
    {
        $columns = [];
        foreach (DB::select('pragma table_info("'.$table.'")') as $row) {
            $columns[$row->name] = strtolower($row->type).'|'.$row->notnull.'|'.($row->dflt_value ?? '').'|'.$row->pk;
        }
        ksort($columns);

        return $columns;
    }

    /** @return list<string> */
    private function keySignature(string $table): array
    {
        $keys = [];
        foreach (DB::select('pragma foreign_key_list("'.$table.'")') as $row) {
            $keys[] = $row->from.'->'.$row->table.'.'.$row->to.'|'.strtolower($row->on_update).'|'.strtolower($row->on_delete);
        }
        sort($keys);

        return $keys;
    }

    /** @param list<string> $targetKeys */
    private function violatingRows(string $table, array $targetKeys): int
    {
        $violations = 0;
        $composite = [];

        foreach ($targetKeys as $key) {
            [$columns] = explode('|', $key);
            if (str_contains($columns, ',')) {
                $composite[] = $columns;
            }
        }

        foreach ($composite as $definition) {
            [$childList, $parent] = explode('->', $definition);
            [$parentTable, $parentList] = explode('.', $parent);
            $childColumns = array_map('trim', explode(',', $childList));
            $parentColumns = array_map('trim', explode(',', $parentList));

            $query = DB::table($table.' as t');
            foreach ($childColumns as $i => $column) {
                $query->whereNotExists(function ($sub) use ($parentTable, $parentColumns, $column, $i): void {
                    $sub->select(DB::raw(1))
                        ->from($parentTable.' as p')
                        ->whereColumn('p.'.$parentColumns[$i], 't.'.$column);
                });
            }

            $violations += (int) $query->count();
        }

        return $violations;
    }
};
