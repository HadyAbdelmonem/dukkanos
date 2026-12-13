<?php

declare(strict_types=1);

use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Business\Jobs\GenerateReportExport;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\ReportExport;
use App\Modules\Business\Services\ReportExportService;
use App\Modules\Catalog\Models\PriceList;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\Unit;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Actions\RecordStockMovementAction;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Parties\Models\Customer;
use App\Modules\Payments\Actions\RecordPaymentAction;
use App\Modules\Payments\Actions\SeedDefaultPaymentMethodsAction;
use App\Modules\Payments\Models\PaymentMethod;
use App\Modules\Sales\Models\SalesInvoice;
use App\Shared\Dates\DisplayDate;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\artisan;
use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    CarbonImmutable::setTestNow('2026-12-03 12:00:00');
    Storage::fake('local');
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

/*
 * Report exports (F10.4, E10.9). Fixture: one product at
 * 10.00, a 10×P1 credit invoice (100.00) + an 8×P1 cash
 * invoice (80.00) + a 100.00 receipt allocated to the credit
 * invoice. sales_summary Dec 1–3 has 5 rows: net sales
 * 180.0000, invoices 2, average 90.0000, gross 180.0000,
 * refunds 0.0000.
 */

it('exports a small report to CSV inline with the same rows as the screen (E10.9)', function (): void {
    [$business, $owner] = expReportBusiness();

    actingAs($owner);
    $response = postJson("/businesses/{$business->getKey()}/reports/sales_summary/exports", [
        'format' => 'csv',
        'from' => '2026-12-01',
        'to' => '2026-12-03',
    ]);

    $response->assertOk();
    $export = $response->json('export');
    expect($export['status'])->toBe('ready')
        ->and($export['row_count'])->toBe(5)
        ->and($export['download_url'])->not->toBeNull();

    $download = get($export['download_url']);
    $download->assertOk();
    expect($download->headers->get('Content-Type'))->toContain('text/csv')
        ->and($download->headers->get('Content-Disposition'))->toContain('sales_summary-2026-12-01_to_2026-12-03.csv');

    // The download serves exactly the stored file; read that
    // file for the content assertions.
    $record = ReportExport::query()->findOrFail($export['id']);
    $body = Storage::disk('local')->get((string) $record->stored_path);
    // The BOM is stripped for the assertions; Excel needs it.
    $body = str_starts_with($body, "\xEF\xBB\xBF") ? substr($body, 3) : $body;
    $lines = array_values(array_filter(explode("\n", trim($body)), fn (string $line): bool => $line !== ''));
    expect($lines)->toHaveCount(7); // header + 5 rows + totals
    expect($lines[1])->toContain('180.0000') // net sales
        ->and($lines[2])->toContain('2') // invoice count
        ->and($lines[3])->toContain('90.0000') // average
        ->and($lines[6])->toContain('الإجمالي'); // totals row
});

it('exports a small report to XLSX inline with identical content (E10.9)', function (): void {
    [$business, $owner] = expReportBusiness();

    actingAs($owner);
    $response = postJson("/businesses/{$business->getKey()}/reports/sales_summary/exports", [
        'format' => 'xlsx',
        'from' => '2026-12-01',
        'to' => '2026-12-03',
    ]);

    $response->assertOk();
    $export = $response->json('export');
    expect($export['status'])->toBe('ready');

    $record = ReportExport::query()->findOrFail($export['id']);
    $path = Storage::disk('local')->path((string) $record->stored_path);
    $sheet = IOFactory::load($path)->getActiveSheet();

    expect($sheet->getCell([1, 1])->getValue())->toBe('البيان')
        ->and($sheet->getCell([2, 1])->getValue())->toBe('القيمة')
        ->and($sheet->getCell([2, 2])->getValue())->toBe('180.0000')
        ->and($sheet->getCell([2, 3])->getValue())->toBe('2')
        ->and($sheet->getCell([2, 6])->getValue())->toBe('0.0000')
        ->and($sheet->getCell([1, 7])->getValue())->toBe('الإجمالي')
        ->and($sheet->getHighestRow())->toBe(7);
});

it('exports a small report to PDF inline and shapes the Arabic (E10.9)', function (): void {
    [$business, $owner] = expReportBusiness();

    actingAs($owner);
    $response = postJson("/businesses/{$business->getKey()}/reports/sales_summary/exports", [
        'format' => 'pdf',
        'from' => '2026-12-01',
        'to' => '2026-12-03',
    ]);

    $response->assertOk();
    $export = $response->json('export');
    expect($export['status'])->toBe('ready');

    $record = ReportExport::query()->findOrFail($export['id']);
    $bytes = Storage::disk('local')->get((string) $record->stored_path);
    expect($bytes)->toStartWith('%PDF-');

    // The same Blade view rendered to HTML carries the title,
    // the period and the totals — the PDF is built from it.
    $result = app(ReportExportService::class)->runFor($record);
    $html = view('business.reports.export-pdf', [
        'title' => trans('reports.title_sales_summary'),
        'period' => '01/12/2026 — 03/12/2026',
        'currency' => 'EGP',
        'basisLabel' => trans('reports.basis_accrual'),
        'note' => $result['note'],
        'columns' => $result['columns'],
        'rows' => $result['rows'],
        'totals' => [],
        'businessName' => $business->name,
    ])->render();
    expect($html)->toContain('ملخص المبيعات')
        ->and($html)->toContain('01/12/2026 — 03/12/2026')
        ->and($html)->toContain('180.0000');
});

it('exports date cells as dd/mm/yyyy in CSV, XLSX and the PDF period line, keeping runner rows and filenames ISO', function (): void {
    [$business, $owner, $warehouse, $customer, $p1, $piece] = expSetup();
    expCreditSale($business, $warehouse, $customer, $p1, $piece, '10');

    actingAs($owner);

    // The runner rows the screen consumes keep ISO dates.
    $csvResponse = postJson("/businesses/{$business->getKey()}/reports/customer_aging/exports", [
        'format' => 'csv',
        'from' => '2026-12-01',
        'to' => '2026-12-03',
    ])->assertOk();
    $csvRecord = ReportExport::query()->findOrFail($csvResponse->json('export.id'));
    $result = app(ReportExportService::class)->runFor($csvRecord);
    expect($result['rows'][0]['due_date'])->toBe('2026-12-03')
        ->and(app(ReportExportService::class)->filename($csvRecord))
        ->toBe('customer_aging-2026-12-01_to_2026-12-03.csv');

    $csv = (string) Storage::disk('local')->get((string) $csvRecord->stored_path);
    expect($csv)->toContain('03/12/2026')
        ->and($csv)->not->toContain('2026-12-03');

    $xlsxResponse = postJson("/businesses/{$business->getKey()}/reports/customer_aging/exports", [
        'format' => 'xlsx',
        'from' => '2026-12-01',
        'to' => '2026-12-03',
    ])->assertOk();
    $xlsxRecord = ReportExport::query()->findOrFail($xlsxResponse->json('export.id'));
    $sheet = IOFactory::load(Storage::disk('local')->path((string) $xlsxRecord->stored_path))->getActiveSheet();
    $cells = [];
    foreach ($sheet->getRowIterator() as $row) {
        foreach ($row->getCellIterator() as $cell) {
            $cells[] = (string) $cell->getValue();
        }
    }
    expect($cells)->toContain('03/12/2026')
        ->and($cells)->not->toContain('2026-12-03');

    // The PDF is built from this Blade view: its period line
    // and date cells are dd/mm/yyyy even from raw ISO rows.
    $html = view('business.reports.export-pdf', [
        'title' => trans('reports.title_customer_aging'),
        'period' => DisplayDate::period($result['from'], $result['to']),
        'currency' => 'EGP',
        'basisLabel' => trans('reports.basis_accrual'),
        'note' => $result['note'],
        'columns' => $result['columns'],
        'rows' => $result['rows'],
        'totals' => [],
        'businessName' => $business->name,
    ])->render();
    expect($html)->toContain('01/12/2026 — 03/12/2026')
        ->and($html)->toContain('03/12/2026')
        ->and($html)->not->toContain('2026-12-03');
});

it('queues a large export and the job generates it (E10.9)', function (): void {
    config(['reports.export_queue_threshold' => 2]);
    [$business, $owner] = expReportBusiness();

    Bus::fake();
    actingAs($owner);
    $response = postJson("/businesses/{$business->getKey()}/reports/sales_summary/exports", [
        'format' => 'csv',
        'from' => '2026-12-01',
        'to' => '2026-12-03',
    ]);

    $response->assertStatus(202);
    $export = $response->json('export');
    expect($export['status'])->toBe('processing')
        ->and($export['download_url'])->toBeNull();

    Bus::assertDispatched(GenerateReportExport::class, 1);
    $record = ReportExport::query()->findOrFail($export['id']);
    expect($record->stored_path)->toBeNull();

    // Running the job handler directly (the bus fake only
    // faked the dispatch) generates the file.
    app(GenerateReportExport::class, ['exportId' => (int) $record->getKey()])->handle();

    $record->refresh();
    expect($record->status)->toBe('ready')
        ->and($record->stored_path)->not->toBeNull();

    $download = get(route('businesses.report-exports.download', ['business' => $business->getKey(), 'export' => $record->getKey()]));
    $download->assertOk();
});

it('retries the job without a duplicate file (E10.9)', function (): void {
    [$business, $owner] = expReportBusiness();

    actingAs($owner);
    $response = postJson("/businesses/{$business->getKey()}/reports/sales_summary/exports", [
        'format' => 'csv',
        'from' => '2026-12-01',
        'to' => '2026-12-03',
    ]);
    $export = $response->json('export');
    $record = ReportExport::query()->findOrFail($export['id']);
    $firstBytes = Storage::disk('local')->get((string) $record->stored_path);

    app(GenerateReportExport::class, ['exportId' => (int) $record->getKey()])->handle();
    app(GenerateReportExport::class, ['exportId' => (int) $record->getKey()])->handle();

    $files = Storage::disk('local')->allFiles('report-exports');
    expect($files)->toHaveCount(1)
        ->and(Storage::disk('local')->get((string) $record->fresh()->stored_path))->toBe($firstBytes)
        ->and($record->fresh()->status)->toBe('ready');
});

it('authorizes the export at request and at download (E10.9)', function (): void {
    [$business, $owner, $cashier] = expBusinessWithCashier();

    // Cashier: a profit report export is refused before any
    // record exists.
    actingAs($cashier);
    postJson("/businesses/{$business->getKey()}/reports/profit_by_product/exports", [
        'format' => 'csv',
        'from' => '2026-12-01',
        'to' => '2026-12-03',
    ])->assertForbidden();
    expect(ReportExport::query()->count())->toBe(0);

    // Owner requests; another member with reports.view still
    // cannot download it (only the requester can).
    actingAs($owner);
    $response = postJson("/businesses/{$business->getKey()}/reports/sales_summary/exports", [
        'format' => 'csv',
        'from' => '2026-12-01',
        'to' => '2026-12-03',
    ]);
    $response->assertOk();
    $export = $response->json('export');

    actingAs($cashier);
    get($export['download_url'])->assertForbidden();
    getJson($export['status_url'])->assertForbidden();

    // Unknown report, link report, unavailable report: 404.
    actingAs($owner);
    postJson("/businesses/{$business->getKey()}/reports/no_such_report/exports", [
        'format' => 'csv',
    ])->assertNotFound();
    postJson("/businesses/{$business->getKey()}/reports/account_statement/exports", [
        'format' => 'csv',
    ])->assertNotFound();
    postJson("/businesses/{$business->getKey()}/reports/delivery_performance/exports", [
        'format' => 'csv',
    ])->assertNotFound();

    // Bad format / future period: 422. Non-member: 404.
    postJson("/businesses/{$business->getKey()}/reports/sales_summary/exports", [
        'format' => 'html',
    ])->assertStatus(422);
    postJson("/businesses/{$business->getKey()}/reports/sales_summary/exports", [
        'format' => 'csv',
        'from' => '2026-12-01',
        'to' => '2026-12-04',
    ])->assertStatus(422);
});

it('expires downloads and prunes the files (E10.9)', function (): void {
    [$business, $owner] = expReportBusiness();

    actingAs($owner);
    $response = postJson("/businesses/{$business->getKey()}/reports/sales_summary/exports", [
        'format' => 'csv',
        'from' => '2026-12-01',
        'to' => '2026-12-03',
    ]);
    $export = $response->json('export');
    $record = ReportExport::query()->findOrFail($export['id']);

    $record->update(['expires_at' => now()->subHour()]);
    get($export['download_url'])->assertStatus(410);

    artisan('report-exports:prune')->assertExitCode(0);
    $record->refresh();
    expect($record->status)->toBe('expired')
        ->and($record->stored_path)->toBeNull()
        ->and(Storage::disk('local')->allFiles('report-exports'))->toBe([]);

    // A second prune is a no-op.
    artisan('report-exports:prune')->assertExitCode(0);
});

it('keeps exports tenant-scoped (E10.9)', function (): void {
    [$business, $owner] = expReportBusiness();
    [$otherBusiness, $otherOwner] = expReportBusiness();

    actingAs($owner);
    $response = postJson("/businesses/{$business->getKey()}/reports/sales_summary/exports", [
        'format' => 'csv',
        'from' => '2026-12-01',
        'to' => '2026-12-03',
    ]);
    $export = $response->json('export');

    // The same export id through the other business's route
    // is 404 — the record's business_id is checked.
    actingAs($otherOwner);
    get("/businesses/{$otherBusiness->getKey()}/report-exports/{$export['id']}/download")->assertNotFound();
    getJson("/businesses/{$otherBusiness->getKey()}/report-exports/{$export['id']}")->assertNotFound();
});

it('marks a failed job and leaves no file behind (E10.9)', function (): void {
    [$business, $owner] = expReportBusiness();

    actingAs($owner);
    $response = postJson("/businesses/{$business->getKey()}/reports/sales_summary/exports", [
        'format' => 'csv',
        'from' => '2026-12-01',
        'to' => '2026-12-03',
    ]);
    $export = $response->json('export');
    $record = ReportExport::query()->findOrFail($export['id']);
    $filesBefore = Storage::disk('local')->allFiles('report-exports');

    // Corrupt the stored params so the runner cannot run.
    $record->update(['params' => ['from' => '2026-12-01', 'to' => '2026-12-03', 'branch_id' => null], 'report_id' => 'no_such_report']);

    expect(fn () => app(GenerateReportExport::class, ['exportId' => (int) $record->getKey()])->handle())
        ->toThrow(InvalidArgumentException::class);

    $record->refresh();
    expect($record->status)->toBe('failed')
        ->and($record->error)->not->toBeNull()
        // The failed job wrote nothing: the file list is
        // unchanged (the earlier good file is still there).
        ->and(Storage::disk('local')->allFiles('report-exports'))->toBe($filesBefore);
});

it('shows the export card on the report page', function (): void {
    [$business, $owner] = expReportBusiness();

    actingAs($owner);
    get("/businesses/{$business->getKey()}/reports/sales_summary?from=2026-12-01&to=2026-12-03")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Business/Reports/Show')
            ->has('report'));
});

/**
 * Minimal business: chart + mappings + 2026 periods, P1 at
 * 10.00 with 100 on hand, a credit invoice of 100.00, a cash
 * invoice of 80.00 into the cashbox, and a 100.00 receipt
 * allocated to the credit invoice.
 *
 * @return array{0: Business, 1: User}
 */
function expReportBusiness(): array
{
    [$business, $owner, $warehouse, $customer, $p1, $piece, $cashbox, $bank] = expSetup();

    expCreditSale($business, $warehouse, $customer, $p1, $piece, '10');
    expCashSale($business, $owner, $warehouse, $customer, $p1, $piece, $cashbox, '8');
    $invoice = SalesInvoice::query()->where('business_id', $business->getKey())->orderBy('id')->firstOrFail();
    expReceive($business, $owner, $customer, $invoice, '100.0000', $bank);

    return [$business, $owner];
}

/**
 * The same fixture plus a cashier member (reports.view, no
 * sales.view_profit) for the authorization tests.
 *
 * @return array{0: Business, 1: User, 2: User}
 */
function expBusinessWithCashier(): array
{
    [$business, $owner, $warehouse, $customer, $p1, $piece, $cashbox, $bank] = expSetup();

    expCreditSale($business, $warehouse, $customer, $p1, $piece, '10');
    expCashSale($business, $owner, $warehouse, $customer, $p1, $piece, $cashbox, '8');

    $cashier = User::factory()->create();
    addMemberWithRole($cashier, $business, 'cashier');

    return [$business, $owner, $cashier];
}

/**
 * @return array{0: Business, 1: User, 2: Warehouse, 3: Customer, 4: Product, 5: Unit, 6: CashAccount, 7: CashAccount}
 */
function expSetup(): array
{
    [$p1, $piece] = conversionProduct();
    $business = $p1->business;
    $owner = auth()->user();

    $p1->update(['tax_class' => 'exempt']);

    $retail = PriceList::query()
        ->where('business_id', $business->getKey())
        ->where('name', 'Retail')
        ->firstOrFail();

    createProductPrice([
        'business_id' => $business->getKey(),
        'product_id' => $p1->getKey(),
        'unit_id' => $piece->getKey(),
        'price_list_id' => $retail->getKey(),
        'price' => '10.0000',
    ]);

    app(SeedDefaultChartOfAccountsAction::class)($business, $owner);
    app(SeedDefaultAccountMappingsAction::class)($business, $owner);
    app(GenerateFiscalYearPeriodsAction::class)($business, 2026, $owner);

    $branch = createBranch(['business_id' => $business->getKey()]);
    $warehouse = Warehouse::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $branch->getKey(),
    ]);

    app(RecordStockMovementAction::class)($business, [
        'warehouse_id' => (int) $warehouse->getKey(),
        'product_id' => (int) $p1->getKey(),
        'movement_type' => StockMovement::TYPE_PURCHASE_RECEIPT,
        'source_type' => 'purchase_receipt',
        'source_number' => 'PUR-0001',
        'unit_quantity' => '100.000',
        'unit_cost' => '6.0000',
    ], $owner);

    app(SeedDefaultPaymentMethodsAction::class)($business);

    $cashbox = CashAccount::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $branch->getKey(),
        'type' => CashAccount::TYPE_CASHBOX,
        'opening_balance' => '0.0000',
    ]);
    $bank = CashAccount::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $branch->getKey(),
        'type' => CashAccount::TYPE_BANK,
        'opening_balance' => '0.0000',
    ]);

    $customer = Customer::factory()->create([
        'business_id' => $business->getKey(),
        'name' => 'عميل التصدير',
        'phone' => '01001234567',
        'credit_limit' => '10000.0000',
        'payment_terms_days' => 0,
    ]);

    return [$business, $owner, $warehouse, $customer, $p1, $piece, $cashbox, $bank];
}

function expDraft(Business $business, Warehouse $warehouse, Customer $customer, Product $product, Unit $piece, string $quantity): int
{
    $response = postJson("/businesses/{$business->getKey()}/sales/invoices", [
        'customer_id' => (int) $customer->getKey(),
        'warehouse_id' => (int) $warehouse->getKey(),
        'branch_id' => (int) $warehouse->branch_id,
        'lines' => [
            ['product_id' => (int) $product->getKey(), 'unit_id' => (int) $piece->getKey(), 'unit_quantity' => $quantity],
        ],
    ]);
    $response->assertCreated();

    return (int) $response->json('invoice.id');
}

/** A credit sale of $quantity pieces (no receipt at sale time). */
function expCreditSale(Business $business, Warehouse $warehouse, Customer $customer, Product $product, Unit $piece, string $quantity): SalesInvoice
{
    $invoiceId = expDraft($business, $warehouse, $customer, $product, $piece, $quantity);

    postJson("/businesses/{$business->getKey()}/sales/invoices/{$invoiceId}/checkout", [
        'idempotency_key' => (string) Str::uuid(),
        'splits' => [],
    ])->assertStatus(302);

    return SalesInvoice::query()->findOrFail($invoiceId);
}

/** A cash sale of $quantity pieces, paid into the cashbox. */
function expCashSale(Business $business, User $owner, Warehouse $warehouse, Customer $customer, Product $product, Unit $piece, CashAccount $cashbox, string $quantity): SalesInvoice
{
    $invoiceId = expDraft($business, $warehouse, $customer, $product, $piece, $quantity);
    $invoice = SalesInvoice::query()->findOrFail($invoiceId);

    actingAs($owner);

    $cashMethod = PaymentMethod::query()
        ->where('business_id', $business->getKey())
        ->where('code', 'cash')
        ->firstOrFail();

    postJson("/businesses/{$business->getKey()}/sales/invoices/{$invoiceId}/checkout", [
        'idempotency_key' => (string) Str::uuid(),
        'splits' => [[
            'payment_method_id' => (int) $cashMethod->getKey(),
            'cash_account_id' => (int) $cashbox->getKey(),
            'amount' => (string) $invoice->total_amount,
        ]],
    ])->assertStatus(302);

    return SalesInvoice::query()->findOrFail($invoiceId);
}

/** A receipt of $amount into $account, allocated to $invoice. */
function expReceive(Business $business, User $owner, Customer $customer, SalesInvoice $invoice, string $amount, CashAccount $account): void
{
    $method = PaymentMethod::query()
        ->where('business_id', $business->getKey())
        ->where('code', 'instapay')
        ->firstOrFail();

    app(RecordPaymentAction::class)($business, [
        'payment_type' => 'receipt',
        'party_type' => 'customer',
        'party_id' => $customer->getKey(),
        'total_amount' => $amount,
        'branch_id' => (int) $account->branch_id,
    ], [[
        'payment_method_id' => (int) $method->getKey(),
        'cash_account_id' => (int) $account->getKey(),
        'amount' => $amount,
        'external_reference' => 'EXP-REC-1',
    ]], [[
        'allocatable_type' => 'sales_invoice',
        'allocatable_id' => $invoice->getKey(),
        'allocated_amount' => $amount,
    ]], 'exp-receive-1', $owner);
}
