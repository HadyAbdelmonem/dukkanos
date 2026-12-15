<?php

use App\Shared\Logging\LogContextProcessor;
use App\Shared\Observability\SlowQueryRecorder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Monolog\Formatter\JsonFormatter;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use Monolog\LogRecord;

use function Pest\Laravel\get;

uses(RefreshDatabase::class);

// F12.13 — Performance & observability (E12.24).

/** @return list<string> */
function pfoIndexNames(string $table): array
{
    return array_column(Schema::getIndexes($table), 'name');
}

it('mints a request id when none is supplied', function () {
    get('/health')
        ->assertOk()
        ->assertHeader('X-Request-Id');

    $id = get('/health')->headers->get('X-Request-Id');

    expect($id)->toBeString()->and(strlen((string) $id))->toBe(36);
});

it('echoes a valid incoming request id and replaces an over-long one', function () {
    get('/health', ['X-Request-Id' => 'pfo-client-id-1'])
        ->assertOk()
        ->assertHeader('X-Request-Id', 'pfo-client-id-1');

    get('/health', ['X-Request-Id' => str_repeat('x', 200)])
        ->assertOk();

    expect(get('/health', ['X-Request-Id' => str_repeat('x', 200)])->headers->get('X-Request-Id'))
        ->not->toBe(str_repeat('x', 200));
});

it('logs slow queries without their binding values', function () {
    config(['performance.slow_query_ms' => 0]);
    app(SlowQueryRecorder::class)->reset();

    // Swap the logger for a Monolog logger with a test handler:
    // the listener's Log::warning lands there, no Mockery needed.
    $handler = new TestHandler;
    Log::swap(new Logger('test', [$handler]));

    DB::select('select ? as marker', ['pfo-secret-value']);

    expect(app(SlowQueryRecorder::class)->count())->toBe(1);

    $slow = array_values(array_filter(
        $handler->getRecords(),
        fn (LogRecord $record): bool => $record->message === 'slow_query',
    ));

    expect($slow)->toHaveCount(1)
        ->and($slow[0]->context['bindings'])->toBe(1)
        ->and($slow[0]->context)->toHaveKeys(['sql', 'duration_ms'])
        ->and((string) json_encode($slow[0]->context))->not->toContain('pfo-secret-value');
});

it('reports the health checks', function () {
    get('/health')
        ->assertOk()
        ->assertJsonPath('status', 'ok')
        ->assertJsonPath('checks.database', 'ok')
        ->assertJsonPath('checks.cache', 'ok')
        ->assertJsonPath('checks.queue', 'ok')
        ->assertJsonPath('checks.disk', 'ok')
        ->assertJsonPath('checks.backups', 'never')
        ->assertJsonPath('last_backup_run', null)
        ->assertJsonStructure(['disk_free_bytes', 'time']);

    expect(get('/health')->json('disk_free_bytes'))->toBeInt();
});

it('verifies the hot indexes exist', function () {
    expect(pfoIndexNames('stock_movements'))
        ->toContain('stock_movements_key_index')
        ->toContain('stock_movements_business_id_source_type_source_id_index')
        ->toContain('stock_movements_business_id_movement_type_index')
        ->and(pfoIndexNames('products'))
        ->toContain('products_business_id_sku_unique')
        ->toContain('products_business_id_barcode_unique')
        ->and(pfoIndexNames('journal_entries'))
        ->toContain('journal_entries_source_unique')
        ->and(pfoIndexNames('sales_invoices'))
        ->toContain('sales_inv_branch_number_unique')
        ->toContain('sales_invoices_key_unique')
        ->and(pfoIndexNames('customers'))
        ->toContain('customers_business_id_phone_unique');
});

it('runs the movements benchmark and reports p50/p95/max', function () {
    // Artisan::call + Artisan::output() (not the artisan() helper's
    // expectsOutputToContain): the helper matches one Mockery
    // expectation per write, so two substrings on the same line
    // can never both match.
    $code = Artisan::call('inventory:benchmark-movements', ['--movements' => 1000]);

    expect($code)->toBe(0)
        ->and(Artisan::output())
        ->toContain('ledger balance')
        ->toContain('movements list')
        ->toContain('source lookup')
        ->toContain('p50')
        ->toContain('p95')
        ->toContain('slow queries observed:');
});

it('provides a structured json log channel with request context', function () {
    expect(config('logging.channels.json'))->toBeArray()
        ->and(config('logging.channels.json.formatter'))->toBe(JsonFormatter::class);

    request()->attributes->set('request_id', 'pfo-test-id');

    $handler = new TestHandler;
    $logger = new Logger('test', [$handler]);
    $logger->pushProcessor(new LogContextProcessor);
    $logger->info('hello');

    $records = $handler->getRecords();

    expect($records)->toHaveCount(1)
        ->and($records[0]->extra['request_id'])->toBe('pfo-test-id')
        ->and($records[0]->extra)->toHaveKeys(['business_id', 'user_id']);
});

it('carries the request id on error responses', function () {
    // The route is behind auth: an anonymous request redirects to
    // login (302), so the 404 must be produced as an owner.
    actingAsOwner();

    get('/businesses/999999')
        ->assertNotFound()
        ->assertHeader('X-Request-Id');
});
