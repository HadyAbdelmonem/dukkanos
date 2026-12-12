<?php

declare(strict_types=1);

use App\Models\AuditLog;
use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Business\Models\Alert;
use App\Modules\Business\Models\Attachment;
use App\Modules\Business\Models\BackupPoint;
use App\Modules\Business\Models\BackupRestore;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Services\AlertEvaluationService;
use App\Modules\Business\Services\BackupDestination;
use App\Modules\Business\Services\BackupKeyService;
use App\Modules\Business\Services\BackupRestoreService;
use App\Modules\Business\Services\BackupRetentionService;
use App\Modules\Business\Services\BackupRunner;
use App\Modules\Catalog\Models\PriceList;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\Unit;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Actions\RecordStockMovementAction;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Parties\Actions\CreateCustomerAction;
use App\Modules\Parties\Models\Customer;
use App\Modules\Payments\Actions\SeedDefaultPaymentMethodsAction;
use App\Modules\Payments\Models\PaymentMethod;
use App\Modules\Sales\Models\SalesInvoice;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\artisan;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\postJson;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    CarbonImmutable::setTestNow('2026-12-02 12:00:00');
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

/** @return array{0: Business, 1: User} */
function bkpBusiness(): array
{
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);

    app(SeedDefaultChartOfAccountsAction::class)($business, $owner);
    app(SeedDefaultAccountMappingsAction::class)($business, $owner);
    app(GenerateFiscalYearPeriodsAction::class)($business, 2026, $owner);
    app(SeedDefaultPaymentMethodsAction::class)($business);

    CashAccount::factory()->create(['business_id' => $business->getKey(), 'type' => CashAccount::TYPE_CASHBOX]);

    return [$business, $owner];
}

/** @param array<string, mixed> $overrides */
function bkpCustomer(Business $business, User $owner, string $name, ?string $phone, array $overrides = []): Customer
{
    return app(CreateCustomerAction::class)($business, array_merge([
        'name' => $name,
        'phone' => $phone,
        'tax_id' => null,
        'credit_limit' => '0',
        'payment_terms_days' => 0,
        'status' => 'active',
        'notes' => null,
        'opening_balance' => '0',
        'tags' => null,
    ], $overrides), [], [], $owner);
}

/** @return array{0: Warehouse, 1: Product, 2: Unit} */
function bkpProductSetup(Business $business, User $owner): array
{
    $branch = createBranch(['business_id' => $business->getKey()]);
    $warehouse = Warehouse::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $branch->getKey(),
    ]);

    $product = createProduct([
        'business_id' => $business->getKey(),
        'tax_class' => 'exempt',
    ]);
    $piece = createUnit(['business_id' => $business->getKey(), 'name_ar' => 'قطعة']);
    assignUnit($product, $piece, 'base', '1');

    app(RecordStockMovementAction::class)($business, [
        'warehouse_id' => (int) $warehouse->getKey(),
        'product_id' => (int) $product->getKey(),
        'movement_type' => StockMovement::TYPE_PURCHASE_RECEIPT,
        'source_type' => 'purchase_receipt',
        'source_number' => 'PUR-0001',
        'unit_quantity' => '100.000',
        'unit_cost' => '6.0000',
    ], $owner);

    $retail = PriceList::query()
        ->where('business_id', $business->getKey())
        ->where('name', 'Retail')
        ->firstOrFail();

    createProductPrice([
        'business_id' => $business->getKey(),
        'product_id' => $product->getKey(),
        'unit_id' => $piece->getKey(),
        'price_list_id' => $retail->getKey(),
        'price' => '10.0000',
    ]);

    return [$warehouse, $product, $piece];
}

function bkpCheckoutInvoice(Business $business, Warehouse $warehouse, Customer $customer, Product $product, Unit $piece, string $amount): SalesInvoice
{
    $response = postJson("/businesses/{$business->getKey()}/sales/invoices", [
        'customer_id' => (int) $customer->getKey(),
        'warehouse_id' => (int) $warehouse->getKey(),
        'lines' => [[
            'product_id' => (int) $product->getKey(),
            'unit_id' => (int) $piece->getKey(),
            'unit_quantity' => '5',
        ]],
    ]);
    $response->assertStatus(201);
    $draftId = (int) $response->json('invoice.id');

    $methodId = (int) PaymentMethod::query()
        ->where('business_id', $business->getKey())
        ->where('code', 'cash')
        ->value('id');
    $accountId = (int) CashAccount::query()
        ->where('business_id', $business->getKey())
        ->where('type', CashAccount::TYPE_CASHBOX)
        ->value('id');

    // The checkout posts the draft AND pays it in one step.
    postJson("/businesses/{$business->getKey()}/sales/invoices/{$draftId}/checkout", [
        'idempotency_key' => (string) Str::uuid(),
        'splits' => [[
            'payment_method_id' => $methodId,
            'cash_account_id' => $accountId,
            'amount' => $amount,
        ]],
    ])->assertStatus(302);

    return SalesInvoice::query()->findOrFail($draftId);
}

function bkpAttachment(Business $business): Attachment
{
    $path = "attachments/{$business->getKey()}/receipt-1.pdf";
    Storage::disk('local')->put($path, '%PDF-1.4 fake receipt');

    return Attachment::query()->create([
        'business_id' => $business->getKey(),
        'attachable_type' => Business::class,
        'attachable_id' => $business->getKey(),
        'uploaded_by' => null,
        'original_name' => 'receipt-1.pdf',
        'mime_type' => 'application/pdf',
        'size' => 19,
        'disk' => 'local',
        'path' => $path,
    ]);
}

/**
 * Rewrites a point's file with a mutated manifest (the injected-failure
 * helper): decrypt, unzip, mutate manifest.json, re-zip, re-encrypt,
 * re-upload, and refresh the point's checksum/size/manifest.
 *
 * @param  callable(array<string, mixed>): array<string, mixed>  $mutate
 */
function bkpRewriteManifest(Business $business, BackupPoint $point, callable $mutate): void
{
    $destination = app(BackupDestination::class);
    $ciphertext = $destination->get((string) $point->storage_path);
    $zipBytes = (string) app(BackupKeyService::class)->encrypterFor($business)->decrypt($ciphertext);

    $tmp = tempnam(sys_get_temp_dir(), 'bkp-');
    expect($tmp)->toBeString();
    file_put_contents((string) $tmp, $zipBytes);

    $zip = new ZipArchive;
    $zip->open((string) $tmp);
    /** @var array<string, mixed> $manifest */
    $manifest = json_decode((string) $zip->getFromName('manifest.json'), true);
    $manifest = $mutate($manifest);
    $zip->addFromString('manifest.json', (string) json_encode($manifest, JSON_UNESCAPED_UNICODE));
    $zip->close();

    $newCiphertext = app(BackupKeyService::class)->encrypterFor($business)->encrypt((string) file_get_contents($tmp));
    unlink($tmp);

    $destination->put((string) $point->storage_path, $newCiphertext);

    $point->update([
        'checksum' => hash('sha256', $newCiphertext),
        'size_bytes' => strlen($newCiphertext),
        'manifest' => $manifest,
    ]);
}

it('runs an hourly backup: succeeded point, checksum verifies, snapshot decrypts', function () {
    [$business, $owner] = bkpBusiness();
    $customer = bkpCustomer($business, $owner, 'Ahmed Mohamed', '01012345678');
    [$warehouse, $product, $piece] = bkpProductSetup($business, $owner);
    bkpCheckoutInvoice($business, $warehouse, $customer, $product, $piece, '50.0000');
    $attachment = bkpAttachment($business);

    $point = app(BackupRunner::class)->runForHour($business, CarbonImmutable::now());

    expect($point->status)->toBe(BackupPoint::STATUS_SUCCEEDED)
        ->and($point->storage_path)->not->toBeNull()
        ->and($point->checksum)->toBe(hash('sha256', app(BackupDestination::class)->get((string) $point->storage_path)));

    /** @var array<string, mixed> $manifest */
    $manifest = $point->manifest;
    expect($manifest['tables']['customers'] ?? 0)->toBeGreaterThanOrEqual(1)
        ->and($manifest['attachments'])->toHaveCount(1);

    $read = app(BackupRunner::class)->readPoint($business, $point);
    /** @var array<string, mixed> $snapshot */
    $snapshot = $read['snapshot'];
    $names = array_column($snapshot['customers'] ?? [], 'name');
    expect($names)->toContain('Ahmed Mohamed')
        ->and($read['attachments'])->toHaveCount(1)
        ->and($read['attachments'][0]['id'])->toBe((int) $attachment->getKey());
});

it('is idempotent: two runs in the same hour write one point', function () {
    [$business] = bkpBusiness();

    $first = app(BackupRunner::class)->runForHour($business, CarbonImmutable::now());
    $second = app(BackupRunner::class)->runForHour($business, CarbonImmutable::now());

    expect($second->getKey())->toBe($first->getKey())
        ->and(BackupPoint::query()->where('business_id', $business->getKey())->count())->toBe(1);
});

it('catches up missed hours: missed points, never a fabricated file', function () {
    [$business] = bkpBusiness();

    // The last successful point was 3 hours ago.
    app(BackupRunner::class)->runForHour($business, CarbonImmutable::now()->subHours(3));

    artisan('backups:run')->assertExitCode(0);

    $points = BackupPoint::query()->where('business_id', $business->getKey())->orderBy('intended_at')->get();

    expect($points)->toHaveCount(4)
        ->and($points[1]->status)->toBe(BackupPoint::STATUS_MISSED)
        ->and($points[1]->storage_path)->toBeNull()
        ->and($points[2]->status)->toBe(BackupPoint::STATUS_MISSED)
        ->and($points[2]->storage_path)->toBeNull()
        ->and($points[3]->status)->toBe(BackupPoint::STATUS_SUCCEEDED)
        ->and($points[3]->storage_path)->not->toBeNull();
});

it('retention keeps 24 hourly plus the newest daily and monthly points, never the newest', function () {
    [$business] = bkpBusiness();
    $businessId = (int) $business->getKey();

    // 30 hourly points over 30 hours (Dec 1 07:00 → Dec 2 12:00).
    for ($i = 29; $i >= 0; $i--) {
        BackupPoint::query()->create([
            'business_id' => $businessId,
            'intended_at' => CarbonImmutable::now()->subHours($i)->startOfHour()->toDateTimeString(),
            'status' => BackupPoint::STATUS_SUCCEEDED,
            'retention_class' => BackupPoint::RETENTION_HOURLY,
            'storage_path' => "fake/{$businessId}/{$i}.bin",
            'size_bytes' => 100,
            'checksum' => str_repeat('a', 64),
        ]);
    }

    $newestId = (int) BackupPoint::query()->where('business_id', $businessId)->orderBy('intended_at', 'desc')->value('id');

    $deleted = app(BackupRetentionService::class)->prune($business);

    // Daily: Dec 2 12:00 + Dec 1 23:00. Monthly: Dec 2 12:00 (same row).
    // Hourly candidates: 28, keep the newest 24 → 4 deleted, 26 kept.
    expect($deleted)->toHaveCount(4)
        ->and(BackupPoint::query()->where('business_id', $businessId)->count())->toBe(26)
        ->and(BackupPoint::query()->find($newestId))->not->toBeNull()
        ->and(BackupPoint::query()->where('business_id', $businessId)->where('intended_at', '2026-12-01 07:00:00')->exists())->toBeFalse();
});

it('integrity: a tampered file fails verification', function () {
    [$business] = bkpBusiness();

    $point = app(BackupRunner::class)->runForHour($business, CarbonImmutable::now());
    $destination = app(BackupDestination::class);
    $destination->put((string) $point->storage_path, $destination->get((string) $point->storage_path).'x');

    expect(fn () => app(BackupRunner::class)->readPoint($business, $point))
        ->toThrow(RuntimeException::class, 'tampered');
});

it('encryption: the ciphertext hides the data and another tenant key cannot open it', function () {
    [$business, $owner] = bkpBusiness();
    bkpCustomer($business, $owner, 'Ahmed Mohamed', '01012345678');

    $point = app(BackupRunner::class)->runForHour($business, CarbonImmutable::now());
    $ciphertext = app(BackupDestination::class)->get((string) $point->storage_path);

    expect($ciphertext)->not->toContain('Ahmed Mohamed');

    [$otherBusiness] = bkpBusiness();

    expect(fn () => app(BackupKeyService::class)->encrypterFor($otherBusiness)->decrypt($ciphertext))
        ->toThrow(Exception::class);
});

it('tenant isolation: the other business sees 404 on list, download and restore', function () {
    [$business] = bkpBusiness();
    $point = app(BackupRunner::class)->runForHour($business, CarbonImmutable::now());

    [$otherBusiness, $otherOwner] = bkpBusiness();
    actingAs($otherOwner);

    get("/businesses/{$business->getKey()}/backups")->assertNotFound();
    get("/businesses/{$business->getKey()}/backups/{$point->getKey()}/download")->assertNotFound();
    get("/businesses/{$business->getKey()}/backups/{$point->getKey()}/restore")->assertNotFound();
});

it('staging verify passes for a good point', function () {
    [$business, $owner] = bkpBusiness();
    $customer = bkpCustomer($business, $owner, 'Ahmed Mohamed', '01012345678');
    [$warehouse, $product, $piece] = bkpProductSetup($business, $owner);
    bkpCheckoutInvoice($business, $warehouse, $customer, $product, $piece, '50.0000');
    bkpAttachment($business);

    $point = app(BackupRunner::class)->runForHour($business, CarbonImmutable::now());
    $result = app(BackupRestoreService::class)->verifyInStaging($business, $point);

    expect($result['ok'])->toBeTrue()
        ->and($result['checks'])->toContain('staging_restore')
        ->and($result['checks'])->toContain('row_counts_and_attachments')
        ->and($result['checks'])->toContain('gl_tie_out');
});

it('restores the tenant to the point: later changes are undone, the lock is released', function () {
    [$business, $owner] = bkpBusiness();
    $customer = bkpCustomer($business, $owner, 'Ahmed Mohamed', '01012345678');
    [$warehouse, $product, $piece] = bkpProductSetup($business, $owner);
    $attachment = bkpAttachment($business);

    $point = app(BackupRunner::class)->runForHour($business, CarbonImmutable::now());

    // Changes AFTER the point: rename the customer, post an invoice,
    // delete the attachment file.
    $customer->update(['name' => 'Renamed After Backup']);
    bkpCheckoutInvoice($business, $warehouse, $customer, $product, $piece, '50.0000');
    Storage::disk('local')->delete((string) $attachment->path);

    $restore = app(BackupRestoreService::class)->restore($business, $point, $owner);

    expect($restore->status)->toBe(BackupRestore::STATUS_SUCCEEDED)
        ->and(Customer::query()->find($customer->getKey())?->name)->toBe('Ahmed Mohamed')
        ->and(SalesInvoice::query()->where('business_id', $business->getKey())->count())->toBe(0)
        ->and(Storage::disk('local')->exists((string) $attachment->path))->toBeTrue()
        ->and($business->fresh()?->restore_lock_at)->toBeNull()
        ->and(AuditLog::query()->where('business_id', $business->getKey())->where('action', 'backups.restored')->exists())->toBeTrue();
});

it('injected failure: a manifest claiming a missing table rolls back, nothing is half-restored', function () {
    [$business, $owner] = bkpBusiness();
    $customer = bkpCustomer($business, $owner, 'Ahmed Mohamed', '01012345678');

    $point = app(BackupRunner::class)->runForHour($business, CarbonImmutable::now());

    bkpRewriteManifest($business, $point, function (array $manifest): array {
        $manifest['tables']['no_such_table'] = 1;

        return $manifest;
    });

    $restore = app(BackupRestoreService::class)->restore($business, $point, $owner);

    expect($restore->status)->toBe(BackupRestore::STATUS_ROLLED_BACK)
        ->and(Customer::query()->find($customer->getKey())?->name)->toBe('Ahmed Mohamed')
        ->and($business->fresh()?->restore_lock_at)->toBeNull()
        ->and(AuditLog::query()->where('business_id', $business->getKey())->where('action', 'backups.restore_failed')->exists())->toBeTrue();
});

it('preview shows the RPO gap and the tables; a manager cannot restore; pausing stops the schedule', function () {
    [$business, $owner] = bkpBusiness();
    bkpCustomer($business, $owner, 'Ahmed Mohamed', '01012345678');

    $point = app(BackupRunner::class)->runForHour($business, CarbonImmutable::now()->subHours(2));
    $preview = app(BackupRestoreService::class)->preview($business, $point);

    expect($preview['rpo_gap_minutes'])->toBe(120)
        ->and($preview['tables']['customers'] ?? 0)->toBeGreaterThanOrEqual(1)
        ->and($preview['total_rows'])->toBeGreaterThan(0);

    // A manager holds backup.manage but restore is owner-only.
    $manager = createUser();
    addMemberWithRole($manager, $business, 'manager');
    actingAs($manager);

    get("/businesses/{$business->getKey()}/backups/{$point->getKey()}/restore")->assertForbidden();
    post("/businesses/{$business->getKey()}/backups/{$point->getKey()}/restore")->assertForbidden();

    // Pausing stops the hourly run and writes an audit row.
    actingAs($owner);
    post("/businesses/{$business->getKey()}/backups/pause")->assertRedirect();

    expect(AuditLog::query()->where('business_id', $business->getKey())->where('action', 'backups.paused')->exists())->toBeTrue();

    artisan('backups:run')->assertExitCode(0);

    expect(BackupPoint::query()->where('business_id', $business->getKey())->where('intended_at', '2026-12-02 12:00:00')->exists())->toBeFalse();
});

it('backup_missed alert fires after a missed hour', function () {
    [$business] = bkpBusiness();

    BackupPoint::query()->create([
        'business_id' => $business->getKey(),
        'intended_at' => '2026-12-02 10:00:00',
        'status' => BackupPoint::STATUS_MISSED,
        'retention_class' => BackupPoint::RETENTION_HOURLY,
        'failure_reason' => 'The scheduler did not run during this hour.',
    ]);

    app(AlertEvaluationService::class)->evaluate($business);

    expect(Alert::query()->where('business_id', $business->getKey())->where('rule_key', 'backup_missed')->where('status', Alert::STATUS_OPEN)->exists())->toBeTrue();
});

it('the backups center renders and a manual backup runs from the UI', function () {
    [$business, $owner] = bkpBusiness();
    actingAs($owner);

    get("/businesses/{$business->getKey()}/backups")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Business/Backups/Index'));

    post("/businesses/{$business->getKey()}/backups")->assertRedirect();

    expect(BackupPoint::query()->where('business_id', $business->getKey())->where('status', BackupPoint::STATUS_SUCCEEDED)->exists())->toBeTrue()
        ->and(AuditLog::query()->where('business_id', $business->getKey())->where('action', 'backups.manual_run')->exists())->toBeTrue();
});

it('shows a nonnegative elapsed age since the newest successful backup', function (int $age) {
    [$business, $owner] = bkpBusiness();
    actingAs($owner);
    $at = CarbonImmutable::now()->subMinutes($age);
    BackupPoint::query()->create([
        'business_id' => $business->id, 'intended_at' => $at,
        'status' => BackupPoint::STATUS_SUCCEEDED, 'retention_class' => BackupPoint::RETENTION_HOURLY,
    ]);
    get("/businesses/{$business->id}/backups")->assertOk()
        ->assertInertia(fn ($page) => $page->component('Business/Backups/Index')
            ->where('gapMinutes', $age)->where('latestAt', $at->toIso8601String()));
})->with([0, 1, 15, 31, 59]);
