<?php

use App\Modules\Parties\Models\Supplier;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Shared\Sequences\DocumentNumberService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Process\Process;

uses(RefreshDatabase::class);

function numbering(): DocumentNumberService
{
    return app(DocumentNumberService::class);
}

/**
 * Two real businesses and two real branches under the first one.
 * Since F2.3, `document_sequences` has foreign keys to `businesses`
 * and `branches`, so the service tests can no longer use bare ids.
 *
 * @return array{int, int, int, int}
 */
function tenants(): array
{
    $business1 = createBusiness();
    $business2 = createBusiness();
    $branch1 = createBranch(['business_id' => $business1->getKey()]);
    $branch2 = createBranch(['business_id' => $business1->getKey()]);

    return [$business1->getKey(), $business2->getKey(), $branch1->getKey(), $branch2->getKey()];
}

it('issues sequential numbers for one business, branch and type', function () {
    [$b1] = tenants();

    expect(numbering()->next($b1, null, 'sales_invoice', 'INV-'))->toBe('INV-0001')
        ->and(numbering()->next($b1, null, 'sales_invoice', 'INV-'))->toBe('INV-0002')
        ->and(numbering()->next($b1, null, 'sales_invoice', 'INV-'))->toBe('INV-0003');
});

it('keeps sequences separate per business and type, distinct across branch scopes', function () {
    [$b1, $b2, $br1, $br2] = tenants();

    // Fix-v2 item 11: branch scopes of one business must NOT each
    // restart at 0001 — documents such as purchase invoices carry
    // a business-wide unique number, so a branch-scoped PI-0001
    // collided with the PI-0001 already issued under another scope.
    expect(numbering()->next($b1, null, 'sales_invoice', 'INV-'))->toBe('INV-0001')
        ->and(numbering()->next($b2, null, 'sales_invoice', 'INV-'))->toBe('INV-0001')
        ->and(numbering()->next($b1, $br1, 'sales_invoice', 'INV-'))->toBe('INV-0002')
        ->and(numbering()->next($b1, $br2, 'sales_invoice', 'INV-'))->toBe('INV-0003')
        // And the older scope continues after the branch scopes,
        // never re-issuing a number a branch already took.
        ->and(numbering()->next($b1, null, 'sales_invoice', 'INV-'))->toBe('INV-0004')
        ->and(numbering()->next($b1, null, 'purchase_order', 'PO-'))->toBe('PO-0001');
});

it('issues distinct numbers for documents created under both branch scopes', function () {
    [$b1, $b2, $br1, $br2] = tenants();
    $supplier = Supplier::factory()
        ->create(['business_id' => $b1]);

    // Purchase invoices: the document type from the fix-v2 report
    // (PI-0001 under one scope, then a branch scope starting at 1).
    $documents = collect([null, $br1, $br2, null])->map(
        fn (?int $branchId) => PurchaseInvoice::factory()->create([
            'business_id' => $b1,
            'branch_id' => $branchId,
            'supplier_id' => $supplier->getKey(),
            'document_number' => numbering()->next($b1, $branchId, 'purchase_invoice', 'PI-'),
        ]),
    );

    expect($documents->pluck('document_number')->all())
        ->toBe(['PI-0001', 'PI-0002', 'PI-0003', 'PI-0004'])
        ->and($documents->pluck('document_number')->unique())->toHaveCount(4);
});

it('keeps the prefix and padding fixed at sequence creation', function () {
    [$b1] = tenants();

    expect(numbering()->next($b1, null, 'sales_invoice', 'INV-', 6))->toBe('INV-000001')
        ->and(numbering()->next($b1, null, 'sales_invoice', 'OTHER-', 2))->toBe('INV-000002');
});

it('releases the number when the surrounding transaction rolls back', function () {
    [$b1] = tenants();

    expect(numbering()->next($b1, null, 'sales_invoice', 'INV-'))->toBe('INV-0001');

    try {
        DB::transaction(function () use ($b1) {
            expect(numbering()->next($b1, null, 'sales_invoice', 'INV-'))->toBe('INV-0002');

            throw new RuntimeException('simulated posting failure');
        });
    } catch (RuntimeException) {
        // Expected: the transaction rolled back.
    }

    // The rolled-back INV-0002 was released, not consumed.
    expect(numbering()->next($b1, null, 'sales_invoice', 'INV-'))->toBe('INV-0002');
});

it('rejects invalid arguments', function () {
    expect(fn () => numbering()->next(0, null, 'sales_invoice'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => numbering()->next(1, 0, 'sales_invoice'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => numbering()->next(1, null, ''))->toThrow(InvalidArgumentException::class)
        ->and(fn () => numbering()->next(1, null, 'sales_invoice', null, 0))->toThrow(InvalidArgumentException::class);
});

it('issues unique, contiguous numbers under real concurrent processes (E1.4)', function () {
    // The suite's default database is sqlite :memory:, which cannot be
    // shared across processes, so this test uses a temp file database and
    // real worker processes. On MySQL (CI/prod) the same service code
    // uses real row locks; here the file lock serializes the writers.
    $database = sys_get_temp_dir().'/dukkanos-e14-'.uniqid().'.sqlite';
    touch($database);

    try {
        config()->set('database.connections.e14test', [
            'driver' => 'sqlite',
            'database' => $database,
            'prefix' => '',
            'foreign_key_constraints' => true,
        ]);

        Schema::connection('e14test')->create('document_sequences', function ($table) {
            $table->id();
            $table->unsignedBigInteger('business_id');
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->string('document_type');
            $table->string('prefix')->nullable();
            $table->unsignedBigInteger('next_number')->default(1);
            $table->unsignedTinyInteger('padding')->default(4);
            $table->timestamps();
            $table->unique(['business_id', 'branch_id', 'document_type']);
        });

        $workers = 8;
        $processes = [];

        for ($i = 0; $i < $workers; $i++) {
            $process = new Process(
                [PHP_BINARY, base_path('tests/Support/allocate-number.php'), $database],
                env: [
                    'APP_ENV' => 'testing',
                    'APP_KEY' => config('app.key'),
                    'DB_CONNECTION' => 'sqlite',
                    'DB_DATABASE' => $database,
                ],
            );
            $process->setTimeout(120);
            $process->start();
            $processes[] = $process;
        }

        $numbers = [];

        foreach ($processes as $process) {
            $process->wait();
            expect($process->isSuccessful())->toBeTrue($process->getErrorOutput());
            $numbers[] = trim($process->getOutput());
        }

        sort($numbers);

        expect($numbers)->toBe([
            'INV-0001', 'INV-0002', 'INV-0003', 'INV-0004',
            'INV-0005', 'INV-0006', 'INV-0007', 'INV-0008',
        ]);
    } finally {
        @unlink($database);
    }
})->group('concurrency');
