<?php

/**
 * Worker for the E1.4 concurrency test (DocumentNumberServiceTest).
 *
 * Boots the application against the database file passed as $argv[1]
 * (via the DB_DATABASE env var set by the parent test) and issues one
 * document number for business 1 / no branch / sales_invoice, printing
 * it on stdout. Retries on SQLITE_BUSY: concurrent writers on a file
 * database serialize on the file lock, and a worker may hit it.
 *
 * Usage: php tests/Support/allocate-number.php <path-to-sqlite-file>
 */

declare(strict_types=1);

use App\Shared\Sequences\DocumentNumberService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\QueryException;

$database = $argv[1] ?? null;

if ($database === null || $database === '') {
    fwrite(STDERR, "Usage: allocate-number.php <sqlite-file>\n");
    exit(2);
}

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$service = $app->make(DocumentNumberService::class);

for ($attempt = 0; $attempt < 30; $attempt++) {
    try {
        fwrite(STDOUT, $service->next(1, null, 'sales_invoice', 'INV-').PHP_EOL);
        exit(0);
    } catch (QueryException $e) {
        if (str_contains($e->getMessage(), 'database is locked') && $attempt < 29) {
            usleep(100_000);

            continue;
        }

        throw $e;
    }
}

fwrite(STDERR, "Gave up after 30 attempts: database stayed locked.\n");
exit(1);
