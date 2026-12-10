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
    $originalDefault = config('database.default');
    config()->set('database.default', 'mysql');
    config()->set('database.connections.mysql.host', '127.0.0.1');
    config()->set('database.connections.mysql.port', 1);
    config()->set('database.connections.mysql.username', 'nobody');
    config()->set('database.connections.mysql.password', 'nobody');
    DB::purge('mysql');

    try {
        get('/health')
            ->assertStatus(503)
            ->assertJsonPath('status', 'degraded')
            ->assertJsonPath('database', 'down');
    } finally {
        // RefreshDatabase rolls back on the default connection at
        // teardown; leaving it pointed at the dead MySQL would
        // fail the rollback instead of the assertion.
        config()->set('database.default', $originalDefault);
        DB::purge('mysql');
    }
});
