<?php

declare(strict_types=1);

use App\Modules\Accounting\Actions\GenerateFiscalYearPeriodsAction;
use App\Modules\Accounting\Actions\PostOpeningBalancesAction;
use App\Modules\Accounting\Actions\SeedDefaultAccountMappingsAction;
use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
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
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\patch;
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
function secBusiness(): array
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

function secCustomer(Business $business, User $owner, string $name = 'Ahmed Mohamed', string $phone = '01012345678'): Customer
{
    return app(CreateCustomerAction::class)($business, [
        'name' => $name,
        'phone' => $phone,
        'tax_id' => null,
        'credit_limit' => '0',
        'payment_terms_days' => 0,
        'status' => 'active',
        'notes' => null,
        'opening_balance' => '0',
        'tags' => null,
    ], [], [], $owner);
}

/** @return array{0: Warehouse, 1: Product, 2: Unit} */
function secProductSetup(Business $business, User $owner): array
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

function secPostInvoice(Business $business, Warehouse $warehouse, Customer $customer, Product $product, Unit $piece): SalesInvoice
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

    postJson("/businesses/{$business->getKey()}/sales/invoices/{$draftId}/post", [
        'idempotency_key' => (string) Str::uuid(),
    ])->assertStatus(302);

    return SalesInvoice::query()->findOrFail($draftId);
}

function secPostOpening(Business $business, User $owner): JournalEntry
{
    return app(PostOpeningBalancesAction::class)(
        $business,
        CarbonImmutable::parse('2026-12-02'),
        ['cash' => '100.0000', 'bank' => '0', 'e_wallet' => '0', 'receivables' => '0', 'inventory' => '0', 'payables' => '0'],
        [],
        $owner,
    );
}

it('sends the secure headers on every web response', function () {
    get('/login')->assertOk()
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
        ->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
});

it('rate-limits password-reset requests per email, not per IP', function () {
    $user = createUser(['email' => 'victim@example.com']);

    for ($i = 0; $i < 5; $i++) {
        post('/forgot-password', ['email' => 'victim@example.com'])->assertStatus(302);
    }

    // The 6th request for the same email is throttled.
    post('/forgot-password', ['email' => 'victim@example.com'])->assertStatus(429);

    // A different email from the same IP is unaffected: the limiter is
    // keyed by IP + email, so one attacker's attempts never lock out
    // another user.
    post('/forgot-password', ['email' => 'other@example.com'])->assertStatus(302);

    // Login throttling lives INSIDE LoginAction (5 attempts / 60s with
    // a localized lockout message + audit row) and is covered by
    // AuthenticationTest — it is deliberately NOT a middleware limiter
    // here, so the action's lockout is never pre-empted by a 429.
    expect($user->fresh()->email)->toBe('victim@example.com');
});

it('404s a foreign business on every record page', function () {
    [$business, $owner] = secBusiness();
    $customer = secCustomer($business, $owner);
    [$warehouse, $product, $piece] = secProductSetup($business, $owner);
    $invoice = secPostInvoice($business, $warehouse, $customer, $product, $piece);
    $entry = secPostOpening($business, $owner);

    $otherOwner = actingAsOwner();
    $other = createBusinessFor($otherOwner);
    actingAs($otherOwner);

    // A member of business B sees nothing of business A — not even
    // whether the record exists.
    get("/businesses/{$business->getKey()}/parties/customers/{$customer->getKey()}")->assertNotFound();
    get("/businesses/{$business->getKey()}/sales/invoices/{$invoice->getKey()}")->assertNotFound();
    get("/businesses/{$business->getKey()}/accounting/journals/{$entry->getKey()}")->assertNotFound();
    get("/businesses/{$business->getKey()}/data-quality")->assertNotFound();

    // And a non-member sees the same 404.
    $stranger = actingAsUser();
    get("/businesses/{$business->getKey()}/parties/customers/{$customer->getKey()}")->assertNotFound();
    expect($stranger->id)->not->toBeNull();
    expect($other->getKey())->not->toBe($business->getKey());
});

it('refuses foreign branch, warehouse and cash-account ids inside a valid business', function () {
    [$business, $owner] = secBusiness();
    $customer = secCustomer($business, $owner);
    [$warehouse, $product, $piece] = secProductSetup($business, $owner);

    $otherOwner = actingAsOwner();
    $other = createBusinessFor($otherOwner);
    $foreignBranch = createBranch(['business_id' => $other->getKey()]);
    $foreignWarehouse = Warehouse::factory()->create([
        'business_id' => $other->getKey(),
        'branch_id' => $foreignBranch->getKey(),
    ]);
    $foreignCash = CashAccount::factory()->create(['business_id' => $other->getKey(), 'type' => CashAccount::TYPE_CASHBOX]);
    actingAs($owner);

    // Another business's warehouse in an invoice draft.
    postJson("/businesses/{$business->getKey()}/sales/invoices", [
        'customer_id' => (int) $customer->getKey(),
        'warehouse_id' => (int) $foreignWarehouse->getKey(),
        'lines' => [[
            'product_id' => (int) $product->getKey(),
            'unit_id' => (int) $piece->getKey(),
            'unit_quantity' => '1',
        ]],
    ])->assertStatus(422)
        ->assertJsonValidationErrors('warehouse_id');

    // Another business's cash account in a checkout split.
    $invoice = secPostInvoice($business, $warehouse, $customer, $product, $piece);
    $methodId = (int) PaymentMethod::query()
        ->where('business_id', $business->getKey())
        ->where('code', 'cash')
        ->value('id');

    postJson("/businesses/{$business->getKey()}/sales/invoices/{$invoice->getKey()}/checkout", [
        'idempotency_key' => (string) Str::uuid(),
        'splits' => [[
            'payment_method_id' => $methodId,
            'cash_account_id' => (int) $foreignCash->getKey(),
            'amount' => '50.0000',
        ]],
    ])->assertStatus(422);
});

it('403s a cashier on an owner-only endpoint', function () {
    [$business, $owner] = secBusiness();

    $cashier = createUser();
    addMemberWithRole($cashier, $business, 'cashier');
    actingAs($cashier);

    patch("/businesses/{$business->getKey()}/settings", [
        'currency' => 'EGP',
    ])->assertForbidden();
});

it('redirects an owner without 2FA to enrollment on a protected route', function () {
    $user = createUser();
    $business = createBusinessFor($user);
    actingAs($user);

    get('/businesses')->assertRedirect('/two-factor/enroll');
    get("/businesses/{$business->getKey()}")->assertRedirect('/two-factor/enroll');
});

it('refuses abusive uploads: double extension, executable content, oversized image', function () {
    [$business, $owner] = secBusiness();

    // A double extension is not a PDF.
    post(
        "/businesses/{$business->getKey()}/attachments",
        ['file' => UploadedFile::fake()->createWithContent('evil.pdf.php', "%PDF-1.4\n")],
        ['Accept' => 'application/json'],
    )->assertStatus(422);

    // PHP content in a .pdf is malformed.
    post(
        "/businesses/{$business->getKey()}/attachments",
        ['file' => UploadedFile::fake()->createWithContent('receipt.pdf', "<?php system(\$_GET['c']);")],
        ['Accept' => 'application/json'],
    )->assertStatus(422);

    // An image over the 5 MB per-kind limit.
    $big = str_repeat('a', 6 * 1024 * 1024);
    post(
        "/businesses/{$business->getKey()}/attachments",
        ['file' => UploadedFile::fake()->createWithContent('photo.jpg', $big)],
        ['Accept' => 'application/json'],
    )->assertStatus(422);
});

it('finds no secrets in tracked files and no tracked .env', function () {
    $tracked = Process::path(base_path())->run('git ls-files')->output();
    $files = array_filter(explode("\n", $tracked));

    expect($files)->not->toContain('.env');

    $patterns = [
        '/ghp_[A-Za-z0-9]{20,}/',
        '/gho_[A-Za-z0-9]{20,}/',
        '/AKIA[0-9A-Z]{16}/',
        '/-----BEGIN (RSA |EC |OPENSSH )?PRIVATE KEY-----/',
        '/sk-live-[A-Za-z0-9]{16,}/',
        '/APP_KEY=base64:[A-Za-z0-9+\/=]{32,}/',
    ];

    $hits = [];
    foreach ($files as $file) {
        $path = base_path($file);
        if (! is_file($path) || ! is_readable($path)) {
            continue;
        }

        $contents = (string) file_get_contents($path);
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $contents) === 1) {
                $hits[] = "{$file} matches {$pattern}";
            }
        }
    }

    expect($hits)->toBe([]);
});
