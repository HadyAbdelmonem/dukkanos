<?php

declare(strict_types=1);

// Regression test for CI run #9 (2 Dec 2026): the
// auto-generated unique index name on
// product_prices was 90 characters, over MySQL's
// 64-character identifier limit, so `migrate:fresh
// --seed` failed on MySQL 8.4 with error 1059
// while sqlite passed silently. This test scans
// every migration and asserts that every index
// name Laravel would generate (or the explicit
// name, when given) fits in 64 characters.
//
// CI run #17 (5 Dec 2026) caught the same class
// again: migration 000226 creates THREE tables,
// and this test used to take only the FIRST
// Schema::create table name in the file, so it
// computed the stamp_duty_assessments unique as
// stamp_duty_rules_... (61 chars, fine) while
// MySQL saw stamp_duty_assessments_... (67
// chars, error 1059). The scan below resolves
// the table PER Schema block.
it('keeps every generated index name within MySQL 64-char limit', function () {
    // No Laravel app is booted in a unit test, so
    // resolve the migrations directory from this
    // file's own location.
    $files = glob(__DIR__.'/../../../database/migrations/*.php');

    expect($files)->not->toBeEmpty();

    $tooLong = [];

    foreach ($files as $file) {
        $source = file_get_contents($file);

        if ($source === false) {
            continue;
        }

        // Split the file into its Schema::create /
        // Schema::table blocks so a multi-table
        // migration is checked against the right
        // table for each index.
        preg_match_all(
            "/Schema::(?:create|table)\('([^']+)'.*?function \(Blueprint \\\$table\).*?\{(.*?)\n        \}\);/s",
            $source,
            $blocks,
            PREG_SET_ORDER,
        );

        // A migration with no Schema block (a
        // backfill, a raw statement) has no
        // indexes to check.
        foreach ($blocks as $block) {
            $table = $block[1];
            $body = $block[2];

            // Array form: ->unique(['a', 'b']) or
            // ->index(['a', 'b'], 'explicit_name').
            preg_match_all(
                "/->(?:unique|index)\(\[([^\]]+)\](?:,\s*'([^']+)')?\)/",
                $body,
                $arrayMatches,
                PREG_SET_ORDER,
            );

            foreach ($arrayMatches as $match) {
                $columns = array_map(
                    fn (string $column) => trim($column, " \t\n\r\0\x0B'\""),
                    explode(',', $match[1]),
                );
                $type = str_contains($match[0], '->unique(') ? 'unique' : 'index';
                $name = ($match[2] ?? '') !== ''
                    ? $match[2]
                    : $table.'_'.implode('_', $columns).'_'.$type;

                if (strlen($name) > 64) {
                    $tooLong[] = basename($file).': '.$name.' ('.strlen($name).' chars)';
                }
            }

            // Single-column string form:
            // ->unique('column') or ->index('column').
            preg_match_all(
                "/->(?:unique|index)\('([^']+)'\)/",
                $body,
                $stringMatches,
                PREG_SET_ORDER,
            );

            foreach ($stringMatches as $match) {
                $type = str_contains($match[0], '->unique(') ? 'unique' : 'index';
                $name = $table.'_'.$match[1].'_'.$type;

                if (strlen($name) > 64) {
                    $tooLong[] = basename($file).': '.$name.' ('.strlen($name).' chars)';
                }
            }
        }
    }

    expect($tooLong)->toBe([]);
});
