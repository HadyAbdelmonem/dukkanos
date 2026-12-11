<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

use function Pest\Laravel\get;

// F1.4 — health endpoint: JSON status + a real database ping.

it('returns ok when the database is reachable', function () {
    get('/health')
        ->assertOk()
        ->assertJsonPath('status', 'ok')
        ->assertJsonPath('database', 'ok')
        ->assertJsonStructure(['app', 'version', 'time']);
});

it('returns degraded with 503 when the database is down', function () {
    // Point the default connection at a closed port so the PDO ping fails.
    // Use a dedicated connection name: mutating the live `mysql`
    // connection config used to leave it pointing at the dead port, and
    // RefreshDatabase's teardown then threw a PDOException from
    // getPdo() instead of the test passing (CI #44 — the default
    // connection there is the live MySQL service).
    $originalDefault = config('database.default');
    config()->set('database.connections.dead', [
        'driver' => 'mysql',
        'host' => '127.0.0.1',
        'port' => 1,
        'database' => 'dukkanos_test',
        'username' => 'nobody',
        'password' => 'nobody',
        'charset' => 'utf8mb4',
        'collation' => 'utf8mb4_unicode_ci',
    ]);
    config()->set('database.default', 'dead');
    DB::purge('dead');

    try {
        get('/health')
            ->assertStatus(503)
            ->assertJsonPath('status', 'degraded')
            ->assertJsonPath('database', 'down');
    } finally {
        // RefreshDatabase rolls back on the default connection at
        // teardown; restore it to the live connection first so the
        // rollback (and the next test) use a reachable database.
        config()->set('database.default', $originalDefault);
        DB::purge('dead');
    }
});

it('still reports ok after the database-down probe', function () {
    get('/health')
        ->assertOk()
        ->assertJsonPath('status', 'ok')
        ->assertJsonPath('database', 'ok');
});
