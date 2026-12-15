<?php

declare(strict_types=1);

// Regression test for CI run #11 (2 Dec 2026):
// migration 000078 `create_payments_table`
// declared `created_by` as NOT NULL with a
// `nullOnDelete()` foreign key, so
// `migrate:fresh --seed` failed on MySQL 8.4
// with error 1830 ("Column 'created_by'
// cannot be NOT NULL: needed in a foreign
// key") while sqlite passed silently. The
// same missing `->nullable()` was latent in
// four more migrations (000082, 000083,
// 000085, 000086). MySQL refuses a SET NULL
// action on a NOT NULL column; sqlite does
// not enforce it. This test scans every
// migration and asserts that every column a
// SET NULL foreign key touches is nullable.
it('keeps every SET NULL foreign key column nullable for MySQL', function () {
    // No Laravel app is booted in a unit test, so
    // resolve the migrations directory from this
    // file's own location.
    $files = glob(__DIR__.'/../../../database/migrations/*.php');

    expect($files)->not->toBeEmpty();

    // A file may hold several Schema blocks
    // (a create plus an ALTER on another
    // table), so each `$table->...;` statement
    // is attributed to the Schema block
    // nearest before it, by byte offset.
    $statementsOf = function (string $source): array {
        preg_match_all("/Schema::(?:create|table)\('([^']+)'/", $source, $schemaMatches, PREG_OFFSET_CAPTURE);

        /** @var array<int, array{0: int, 1: string}> $blocks */
        $blocks = [];
        foreach ($schemaMatches[1] as $index => $match) {
            $blocks[] = [$schemaMatches[0][$index][1], $match[0]];
        }

        $statements = [];
        preg_match_all('/\$table->[^;]+;/', $source, $statementMatches, PREG_OFFSET_CAPTURE);

        foreach ($statementMatches[0] as $match) {
            $offset = $match[1];
            $table = null;

            foreach ($blocks as [$blockOffset, $blockTable]) {
                if ($blockOffset <= $offset) {
                    $table = $blockTable;
                }
            }

            $statements[] = [$table, $match[0]];
        }

        return $statements;
    };

    // Pass 1: table → column → nullable, from
    // every column definition in every file
    // (an ALTER migration's foreign key may
    // point at a column defined in the table's
    // create migration).
    /** @var array<string, array<string, bool>> $nullable */
    $nullable = [];

    foreach ($files as $file) {
        $source = file_get_contents($file);

        if ($source === false) {
            continue;
        }

        foreach ($statementsOf($source) as [$table, $statement]) {
            if ($table === null || ! str_contains($statement, '->nullable()')) {
                continue;
            }

            preg_match_all("/->(?:foreignId|unsignedBigInteger|bigInteger|integer|unsignedInteger|unsignedTinyInteger|tinyInteger)\('([^']+)'\)/", $statement, $columnMatches);

            foreach ($columnMatches[1] as $column) {
                $nullable[$table][$column] = true;
            }
        }
    }

    // Pass 2: every SET NULL foreign key must
    // touch a nullable column.
    $violations = [];

    foreach ($files as $file) {
        $source = file_get_contents($file);

        if ($source === false) {
            continue;
        }

        foreach ($statementsOf($source) as [$table, $statement]) {
            if (! str_contains($statement, 'nullOnDelete()') && ! str_contains($statement, 'nullOnUpdate()')) {
                continue;
            }

            preg_match("/->(?:foreignId|foreign)\('([^']+)'\)/", $statement, $columnMatch);
            $column = $columnMatch[1] ?? null;

            if ($column === null || $table === null) {
                $violations[] = basename($file).': SET NULL foreign key with an unrecognised column or table';

                continue;
            }

            if (! ($nullable[$table][$column] ?? false)) {
                $violations[] = basename($file).': '.$table.'.'.$column.' is NOT NULL but its foreign key uses SET NULL';
            }
        }
    }

    expect($violations)->toBe([]);
});
