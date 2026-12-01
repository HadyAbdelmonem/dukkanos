<?php

use Illuminate\Support\Facades\DB;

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
    config()->set('database.default', 'mysql');
    config()->set('database.connections.mysql.host', '127.0.0.1');
    config()->set('database.connections.mysql.port', 1);
    config()->set('database.connections.mysql.username', 'nobody');
    config()->set('database.connections.mysql.password', 'nobody');
    DB::purge('mysql');

    get('/health')
        ->assertStatus(503)
        ->assertJsonPath('status', 'degraded')
        ->assertJsonPath('database', 'down');
});
