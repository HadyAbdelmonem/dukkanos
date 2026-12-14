<?php

declare(strict_types=1);

/**
 * Copies every row from the live SQLite database into MySQL.
 *
 * The schema is not created here: run `php artisan migrate --force` on
 * the empty MySQL database first, then this script fills it. It refuses
 * to run against a MySQL database that already holds rows in a table it
 * is about to fill, so a half-finished run is never silently merged.
 *
 * Per table it reports: rows read, rows written, a checksum of the ids
 * and a checksum of the numeric columns, so a mismatch is visible
 * table by table instead of at the end.
 *
 * Usage (on the server, with the MySQL credentials in the environment):
 *   SQLITE_PATH=/home/dukkanos/www/dukkanos/database/database.sqlite \
 *   DB_CONNECTION=mysql DB_HOST=... DB_DATABASE=... DB_USERNAME=... DB_PASSWORD=... \
 *   php scripts/migrate-sqlite-to-mysql.php [--dry-run]
 */

$root = dirname(__DIR__);
require $root.'/vendor/autoload.php';

$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

$dryRun = in_array('--dry-run', $argv, true);
$sqlitePath = getenv('SQLITE_PATH') ?: $root.'/database/database.sqlite';

if (! is_file($sqlitePath)) {
    fwrite(STDERR, "SQLite file not found: {$sqlitePath}\n");
    exit(1);
}

$source = new PDO('sqlite:'.$sqlitePath, null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
$source->exec('PRAGMA busy_timeout = 5000');

$driver = DB::connection()->getDriverName();

if ($driver !== 'mysql') {
    fwrite(STDERR, "Target connection must be mysql, got {$driver}\n");
    exit(1);
}

$tables = $source->query(
    "select name from sqlite_master where type = 'table' and name not like 'sqlite_%' order by name"
)->fetchAll(PDO::FETCH_COLUMN);

// Laravel's own bookkeeping stays behind: the target's migrations table
// is what the target's migrate run wrote.
$skip = ['migrations', 'sqlite_sequence'];

$report = [];
$problems = [];

foreach ($tables as $table) {
    if (in_array($table, $skip, true)) {
        continue;
    }

    if (! Schema::hasTable($table)) {
        $problems[] = "{$table}: missing on the target (run migrations first)";
        continue;
    }

    $columnInfo = $source->query("pragma table_info('{$table}')")->fetchAll(PDO::FETCH_ASSOC);
    $sourceColumns = array_column($columnInfo, 'name');
    // Money and quantities: a truncated decimal shows up as a sum that
    // does not match, which a row count alone would hide.
    $numericColumns = [];
    foreach ($columnInfo as $info) {
        $type = strtoupper((string) ($info['type'] ?? ''));
        if (preg_match('/DECIMAL|NUMERIC|REAL|FLOAT|DOUBLE|INT/', $type) === 1 && $info['name'] !== 'id') {
            $numericColumns[] = $info['name'];
        }
    }
    $targetColumns = Schema::getColumnListing($table);
    $columns = array_values(array_intersect($sourceColumns, $targetColumns));

    if ($columns === []) {
        $problems[] = "{$table}: no shared columns";
        continue;
    }

    $onlySource = array_diff($sourceColumns, $targetColumns);
    $onlyTarget = array_diff($targetColumns, $sourceColumns);

    $count = (int) $source->query("select count(*) from \"{$table}\"")->fetchColumn();

    $existing = (int) DB::table($table)->count();

    if ($existing > 0 && ! $dryRun) {
        $problems[] = "{$table}: target already holds {$existing} rows — refusing to merge";
        continue;
    }

    if ($count === 0) {
        $report[$table] = ['rows' => 0, 'written' => 0, 'note' => 'empty'];
        continue;
    }

    // Checksums computed on the source, compared on the target after
    // the copy: the id sum catches missing or duplicated rows, the
    // numeric sum catches truncated decimals.
    $idSum = $columns[0] === 'id'
        ? (string) $source->query("select coalesce(sum(id), 0) from \"{$table}\"")->fetchColumn()
        : null;

    $sourceSums = [];
    foreach ($numericColumns as $column) {
        $sourceSums[$column] = (string) $source->query(
            'select coalesce(sum("'.$column.'"), 0) from "'.$table.'"'
        )->fetchColumn();
    }

    $written = 0;
    $offset = 0;
    $chunk = 500;

    if (! $dryRun) {
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
    }

    try {
        while ($offset < $count) {
            $rows = $source->query(
                'select '.implode(', ', array_map(fn ($c) => '"'.$c.'"', $columns))
                .' from "'.$table.'" order by rowid limit '.$chunk.' offset '.$offset
            )->fetchAll(PDO::FETCH_ASSOC);

            if ($rows === []) {
                break;
            }

            if (! $dryRun) {
                DB::table($table)->insert($rows);
            }

            $written += count($rows);
            $offset += $chunk;
        }
    } catch (Throwable $e) {
        $problems[] = "{$table}: ".$e->getMessage();
        if (! $dryRun) {
            DB::statement('SET FOREIGN_KEY_CHECKS=1');
        }
        $report[$table] = ['rows' => $count, 'written' => $written, 'failed' => true];
        continue;
    }

    if (! $dryRun) {
        DB::statement('SET FOREIGN_KEY_CHECKS=1');
    }

    $targetCount = $dryRun ? $written : (int) DB::table($table)->count();
    $targetIdSum = ($idSum !== null && ! $dryRun) ? (string) DB::table($table)->sum('id') : null;

    $sumMismatch = [];
    if (! $dryRun) {
        foreach ($sourceSums as $column => $sourceSum) {
            $targetSum = (string) DB::table($table)->sum($column);
            if (bccomp(number_format((float) $sourceSum, 4, '.', ''), number_format((float) $targetSum, 4, '.', ''), 4) !== 0) {
                $sumMismatch[$column] = ['source' => $sourceSum, 'target' => $targetSum];
            }
        }
    }

    $report[$table] = array_filter([
        'rows' => $count,
        'written' => $targetCount,
        'id_sum_source' => $idSum,
        'id_sum_target' => $targetIdSum,
        'source_only_columns' => $onlySource === [] ? null : array_values($onlySource),
        'target_only_columns' => $onlyTarget === [] ? null : array_values($onlyTarget),
        'sum_mismatch' => $sumMismatch === [] ? null : $sumMismatch,
        'ok' => $targetCount === $count
            && ($idSum === null || $idSum === $targetIdSum)
            && $sumMismatch === [],
    ], fn ($v) => $v !== null);

    if ($report[$table]['ok'] === false) {
        $problems[] = "{$table}: copied {$targetCount} of {$count}"
            .($idSum !== null ? " (id sum {$idSum} vs {$targetIdSum})" : '')
            .($sumMismatch === [] ? '' : ' (numeric sums differ: '.implode(', ', array_keys($sumMismatch)).')');
    }
}

$mismatched = array_filter($report, fn ($r) => ($r['ok'] ?? true) === false);

echo json_encode([
    'dry_run' => $dryRun,
    'sqlite' => $sqlitePath,
    'tables' => count($report),
    'rows' => array_sum(array_column($report, 'rows')),
    'mismatched_tables' => count($mismatched),
    'problems' => $problems,
    'report' => $report,
], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), "\n";

exit($problems === [] ? 0 : 2);
