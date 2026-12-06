<?php

declare(strict_types=1);

use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Jobs\ProcessCatalogImport;
use App\Modules\Catalog\Models\Brand;
use App\Modules\Catalog\Models\CatalogImport;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Support\CatalogSpreadsheetService;
use App\Modules\Identity\Models\User;
use App\Modules\Parties\Models\Supplier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;

uses(RefreshDatabase::class);

/** @return array{0: Business, 1: User, 2: Category} */
function importBusiness(): array
{
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $category = createCategory(['business_id' => $business->getKey(), 'name_ar' => 'تأسيس']);
    createUnit(['business_id' => $business->getKey(), 'name_ar' => 'قطعة']);

    return [$business, $owner, $category];
}

/**
 * @param  array<int, array<int, string|null>>  $rows
 */
function importFile(array $rows, string $name = 'import.xlsx'): UploadedFile
{
    $service = new CatalogSpreadsheetService;
    $spreadsheet = $service->buildExport($rows);
    $path = $service->writeToTemp($spreadsheet, 'xlsx');

    return new UploadedFile($path, $name, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
}

/**
 * @param  array<int, string|null>  $overrides
 * @return array<int, string|null>
 */
function validRow(array $overrides = []): array
{
    $row = [
        'لمبة LED موفرة 9 وات', 'LED Lamp 9W', 'LED-9W', '6221001111111',
        'تأسيس', null, 'قطعة', '45.5', 'لمبه ليد; سلك', 'SUP-777', 'لمبه ليد 9 وات', null,
    ];

    // Positional overrides (array_merge would append, not
    // replace, numeric keys).
    foreach ($overrides as $index => $value) {
        $row[$index] = $value;
    }

    return $row;
}

it('uploads a file, previews it and applies it in skip mode', function () {
    [$business] = importBusiness();
    Storage::fake('local');

    $response = post("/businesses/{$business->getKey()}/catalog/imports", [
        'file' => importFile([validRow(), validRow(['لمبة LED موفرة 12 وات', 'LED Lamp 12W', 'LED-12W', '6221002222222'])]),
    ]);
    $response->assertRedirect();

    $import = CatalogImport::query()->firstOrFail();
    expect($import->total_rows)->toBe(2)
        ->and($import->valid_rows)->toBe(2)
        ->and($import->invalid_rows)->toBe(0)
        ->and($import->preview)->toHaveCount(2);

    // QUEUE_CONNECTION=sync in tests: the apply POST runs
    // the job synchronously.
    post("/businesses/{$business->getKey()}/catalog/imports/{$import->getKey()}/apply", [
        'duplicate_mode' => 'skip',
    ])->assertRedirect();

    $import->refresh();
    expect($import->status)->toBe(CatalogImport::STATUS_COMPLETED)
        ->and($import->created_count)->toBe(2)
        ->and(Product::query()->where('business_id', $business->getKey())->count())->toBe(2)
        ->and(Product::query()->where('sku', 'LED-9W')->firstOrFail()->search_text)->toContain('لمبه');
});

it('reports invalid rows in the preview and applies only the valid ones', function () {
    [$business] = importBusiness();
    Storage::fake('local');

    // An unknown category is auto-created now, so the
    // invalid-category case is an EMPTY category cell.
    $badCategory = validRow(['كابل', 'Cable', 'CAB-1', '6221003333333', null]);
    $badBarcode = validRow(['لمبة', 'Lamp', 'LED-9W', 'ABC']);
    $badPrice = validRow(['مفتاح', 'Switch', 'SW-1', '6221004444444', 'تأسيس', null, 'قطعة', '-5']);

    post("/businesses/{$business->getKey()}/catalog/imports", [
        'file' => importFile([validRow(), $badCategory, $badBarcode, $badPrice]),
    ])->assertRedirect();

    $import = CatalogImport::query()->firstOrFail();
    expect($import->total_rows)->toBe(4)
        ->and($import->valid_rows)->toBe(1)
        ->and($import->invalid_rows)->toBe(3);

    post("/businesses/{$business->getKey()}/catalog/imports/{$import->getKey()}/apply", [
        'duplicate_mode' => 'skip',
    ])->assertRedirect();

    $import->refresh();
    expect($import->status)->toBe(CatalogImport::STATUS_COMPLETED)
        ->and($import->created_count)->toBe(1)
        ->and($import->failed_count)->toBe(3)
        ->and($import->error_file_path)->not->toBeNull()
        ->and(Product::query()->where('business_id', $business->getKey())->count())->toBe(1);
});

it('refuses a file whose headers do not match the template', function () {
    [$business] = importBusiness();
    Storage::fake('local');

    // A file with English headers instead of the Arabic
    // template headers.
    $spreadsheet = new Spreadsheet;
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->fromArray(['Name', 'SKU', 'Barcode'], null, 'A1');
    $sheet->fromArray(['لمبة', 'LED-9W', '6221001111111'], null, 'A2');
    $service = new CatalogSpreadsheetService;
    $path = $service->writeToTemp($spreadsheet, 'xlsx');
    $file = new UploadedFile($path, 'bad.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

    post("/businesses/{$business->getKey()}/catalog/imports", [
        'file' => $file,
    ])->assertSessionHasErrors('file');

    expect(CatalogImport::query()->count())->toBe(0);
});

it('applies the duplicate decision: skip, update and create', function () {
    [$business, , $category] = importBusiness();
    Storage::fake('local');

    $existing = createProduct([
        'business_id' => $business->getKey(),
        'category_id' => $category->getKey(),
        'name_ar' => 'لمبة LED موفرة 9 وات',
        'sku' => 'LED-9W',
        'barcode' => '6221001111111',
    ]);

    $apply = function (string $mode) use ($business): CatalogImport {
        post("/businesses/{$business->getKey()}/catalog/imports", [
            'file' => importFile([validRow(['لمبة LED موفرة 9 وات', 'LED Lamp 9W Updated', 'LED-9W', '6221001111111'])]),
        ])->assertRedirect();
        $import = CatalogImport::query()->latest('id')->firstOrFail();
        post("/businesses/{$business->getKey()}/catalog/imports/{$import->getKey()}/apply", [
            'duplicate_mode' => $mode,
        ])->assertRedirect();

        return $import->refresh();
    };

    $skipped = $apply('skip');
    expect($skipped->skipped_count)->toBe(1)
        ->and($existing->fresh()->name_en)->not->toBe('LED Lamp 9W Updated');

    $updated = $apply('update');
    expect($updated->updated_count)->toBe(1)
        ->and($existing->fresh()->name_en)->toBe('LED Lamp 9W Updated');

    $created = $apply('create');
    expect($created->failed_count)->toBe(1)
        ->and(Product::query()->where('business_id', $business->getKey())->count())->toBe(1);
});

it('skips a row whose SKU matches but whose name differs (no name fallback)', function () {
    [$business, , $category] = importBusiness();
    Storage::fake('local');

    createProduct([
        'business_id' => $business->getKey(),
        'category_id' => $category->getKey(),
        'name_ar' => 'لمبة LED موفرة 9 وات',
        'sku' => 'LED-9W',
    ]);

    // Same SKU, a DIFFERENT name: the SKU match decides,
    // the name fallback must not create a second product.
    post("/businesses/{$business->getKey()}/catalog/imports", [
        'file' => importFile([validRow(['كابل كهرباء 2.5 مم', 'Cable 2.5mm', 'LED-9W', '6221008888888'])]),
    ])->assertRedirect();
    $import = CatalogImport::query()->firstOrFail();
    post("/businesses/{$business->getKey()}/catalog/imports/{$import->getKey()}/apply", [
        'duplicate_mode' => 'skip',
    ])->assertRedirect();

    $import->refresh();
    expect($import->skipped_count)->toBe(1)
        ->and($import->created_count)->toBe(0)
        ->and(Product::query()->where('business_id', $business->getKey())->count())->toBe(1)
        ->and(Product::query()->where('sku', 'LED-9W')->firstOrFail()->name_ar)->toBe('لمبة LED موفرة 9 وات')
        // A skip adds NOTHING — no alias redirect either
        // (the redirect is only for name-only duplicates).
        ->and(Product::query()->where('sku', 'LED-9W')->firstOrFail()->aliases()->count())->toBe(0);
});

it('creates an alias redirect for a name-only duplicate in skip mode', function () {
    [$business, , $category] = importBusiness();
    Storage::fake('local');

    createProduct([
        'business_id' => $business->getKey(),
        'category_id' => $category->getKey(),
        'name_ar' => 'لمبة LED موفرة 9 وات',
        'sku' => 'LED-9W',
    ]);

    // Same name after normalisation (ته → ه), new SKU:
    // a name-only duplicate.
    post("/businesses/{$business->getKey()}/catalog/imports", [
        'file' => importFile([validRow(['لمبه LED موفره 9 وات', 'LED Bulb 9W', 'LED-9X', '6221009999999'])]),
    ])->assertRedirect();
    $import = CatalogImport::query()->firstOrFail();
    post("/businesses/{$business->getKey()}/catalog/imports/{$import->getKey()}/apply", [
        'duplicate_mode' => 'skip',
    ])->assertRedirect();

    $import->refresh();
    expect($import->skipped_count)->toBe(1)
        ->and(Product::query()->where('business_id', $business->getKey())->count())->toBe(1)
        ->and(Product::query()->where('sku', 'LED-9W')->firstOrFail()->aliases()->pluck('alias')->all())
        ->toContain('لمبه led موفره 9 وات');
});

it('is idempotent: re-applying the same file in update mode creates nothing new', function () {
    [$business] = importBusiness();
    Storage::fake('local');

    post("/businesses/{$business->getKey()}/catalog/imports", [
        'file' => importFile([validRow()]),
    ])->assertRedirect();
    $import = CatalogImport::query()->firstOrFail();
    post("/businesses/{$business->getKey()}/catalog/imports/{$import->getKey()}/apply", [
        'duplicate_mode' => 'update',
    ])->assertRedirect();

    expect(Product::query()->where('business_id', $business->getKey())->count())->toBe(1);

    // A fresh import of the same file in update mode.
    post("/businesses/{$business->getKey()}/catalog/imports", [
        'file' => importFile([validRow()]),
    ])->assertRedirect();
    $second = CatalogImport::query()->latest('id')->firstOrFail();
    post("/businesses/{$business->getKey()}/catalog/imports/{$second->getKey()}/apply", [
        'duplicate_mode' => 'update',
    ])->assertRedirect();

    $second->refresh();
    expect($second->updated_count)->toBe(1)
        ->and($second->created_count)->toBe(0)
        ->and(Product::query()->where('business_id', $business->getKey())->count())->toBe(1);
});

it('forbids importing for a cashier and 404s a foreign business', function () {
    [$business] = importBusiness();
    $cashier = createUser();
    addMemberWithRole($cashier, $business, 'cashier');
    actingAs($cashier);

    post("/businesses/{$business->getKey()}/catalog/imports", [
        'file' => importFile([validRow()]),
    ])->assertForbidden();

    // A business the cashier has no access to: 404, not 403.
    $stranger = createUser();
    $foreign = createBusinessFor($stranger);
    get("/businesses/{$foreign->getKey()}/catalog/imports")->assertNotFound();
});

it('applies a 250-row file across the 100-row chunk boundary', function () {
    [$business] = importBusiness();
    Storage::fake('local');

    $rows = [];
    for ($i = 1; $i <= 250; $i++) {
        $rows[] = validRow([
            "منتج {$i}", "Product {$i}", "PRD-{$i}", '622100'.str_pad((string) $i, 7, '0', STR_PAD_LEFT),
        ]);
    }

    post("/businesses/{$business->getKey()}/catalog/imports", [
        'file' => importFile($rows),
    ])->assertRedirect();
    $import = CatalogImport::query()->firstOrFail();
    expect($import->total_rows)->toBe(250);

    post("/businesses/{$business->getKey()}/catalog/imports/{$import->getKey()}/apply", [
        'duplicate_mode' => 'skip',
    ])->assertRedirect();

    $import->refresh();
    expect($import->status)->toBe(CatalogImport::STATUS_COMPLETED)
        ->and($import->processed_rows)->toBe(250)
        ->and($import->created_count)->toBe(250)
        ->and(Product::query()->where('business_id', $business->getKey())->count())->toBe(250);
});

it('links the imported supplier code and default supplier to a real supplier', function () {
    [$business] = importBusiness();
    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);

    $response = post("/businesses/{$business->getKey()}/catalog/imports", [
        'file' => importFile([validRow([11 => (string) $supplier->getKey()])]),
    ]);
    $response->assertRedirect();

    $import = CatalogImport::query()->firstOrFail();
    expect($import->valid_rows)->toBe(1);

    post("/businesses/{$business->getKey()}/catalog/imports/{$import->getKey()}/apply", [
        'duplicate_mode' => 'create',
    ])->assertRedirect();

    $product = Product::query()->where('business_id', $business->getKey())->firstOrFail();

    expect($product->default_supplier_id)->toBe($supplier->getKey())
        ->and($product->supplierCodes()->firstOrFail()->supplier_id)->toBe($supplier->getKey());
});

it('marks a row with an unknown supplier id as invalid', function () {
    [$business] = importBusiness();

    $response = post("/businesses/{$business->getKey()}/catalog/imports", [
        'file' => importFile([validRow([11 => '999999'])]),
    ]);
    $response->assertRedirect();

    $import = CatalogImport::query()->firstOrFail();

    expect($import->total_rows)->toBe(1)
        ->and($import->valid_rows)->toBe(0)
        ->and($import->invalid_rows)->toBe(1);
});

it('records a failure instead of getting stuck when the file disappears before apply', function () {
    [$business] = importBusiness();
    Storage::fake('local');

    post("/businesses/{$business->getKey()}/catalog/imports", [
        'file' => importFile([validRow()]),
    ])->assertRedirect();
    $import = CatalogImport::query()->firstOrFail();

    // The file is gone before the job runs (interrupted
    // import). Run the job directly: it must record the
    // failure, not leave the import in 'applying'.
    Storage::disk('local')->delete($import->stored_path);

    try {
        (new ProcessCatalogImport($import->getKey()))->handle();
        throw new RuntimeException('The job should have thrown.');
    } catch (Throwable) {
        // Expected: the file is unreadable.
    }

    $import->refresh();
    expect($import->status)->toBe(CatalogImport::STATUS_FAILED)
        ->and($import->error)->not->toBeNull()
        ->and($import->processed_rows)->toBe(0);

    // A failed import can be re-applied once the file is
    // back (the endpoint allows pending + failed).
    $file = importFile([validRow()]);
    Storage::disk('local')->put($import->stored_path, file_get_contents($file->getRealPath()) ?: '');
    $import->update(['status' => CatalogImport::STATUS_PENDING]);
    post("/businesses/{$business->getKey()}/catalog/imports/{$import->getKey()}/apply", [
        'duplicate_mode' => 'skip',
    ])->assertRedirect();

    $import->refresh();
    expect($import->status)->toBe(CatalogImport::STATUS_COMPLETED)
        ->and($import->created_count)->toBe(1);
});

it('auto-creates a missing brand as active and lists it in the preview and summary', function () {
    [$business] = importBusiness();
    Storage::fake('local');

    post("/businesses/{$business->getKey()}/catalog/imports", [
        'file' => importFile([validRow([5 => 'ABB'])]),
    ])->assertRedirect();

    $import = CatalogImport::query()->firstOrFail();
    expect($import->new_brands)->toBe(['ABB']);

    post("/businesses/{$business->getKey()}/catalog/imports/{$import->getKey()}/apply", [
        'duplicate_mode' => 'skip',
    ])->assertRedirect();

    $import->refresh();
    $brand = Brand::query()->where('business_id', $business->getKey())->where('name', 'ABB')->firstOrFail();

    expect($import->status)->toBe(CatalogImport::STATUS_COMPLETED)
        ->and($import->created_count)->toBe(1)
        ->and($import->created_brands)->toBe(['ABB'])
        ->and($brand->is_active)->toBeTrue()
        ->and(Product::query()->where('business_id', $business->getKey())->firstOrFail()->brand_id)->toBe($brand->getKey());

    // The summary page shows the created brand.
    get("/businesses/{$business->getKey()}/catalog/imports/{$import->getKey()}")->assertOk()->assertSee('ABB');
});

it('matches brands case-insensitively and trims spaces instead of creating duplicates', function () {
    [$business] = importBusiness();
    Storage::fake('local');
    $brand = createBrand(['business_id' => $business->getKey(), 'name' => 'ABB', 'is_active' => true]);

    $rows = [
        validRow([5 => 'abb']),
        validRow(['لمبة LED موفرة 12 وات', 'LED Lamp 12W', 'LED-12W', '6221002222222', 'تأسيس', 'ABB ']),
    ];

    post("/businesses/{$business->getKey()}/catalog/imports", [
        'file' => importFile($rows),
    ])->assertRedirect();

    $import = CatalogImport::query()->firstOrFail();
    expect($import->new_brands)->toBe([]);

    post("/businesses/{$business->getKey()}/catalog/imports/{$import->getKey()}/apply", [
        'duplicate_mode' => 'skip',
    ])->assertRedirect();

    $import->refresh();

    expect($import->status)->toBe(CatalogImport::STATUS_COMPLETED)
        ->and($import->created_count)->toBe(2)
        ->and($import->created_brands)->toBe([])
        ->and(Brand::query()->where('business_id', $business->getKey())->count())->toBe(1)
        ->and(Product::query()->where('sku', 'LED-9W')->firstOrFail()->brand_id)->toBe($brand->getKey())
        ->and(Product::query()->where('sku', 'LED-12W')->firstOrFail()->brand_id)->toBe($brand->getKey());
});

it('lists distinct new brands in first-appearance order in the preview', function () {
    [$business] = importBusiness();
    Storage::fake('local');

    $rows = [
        validRow([5 => 'ABB']),
        validRow(['لمبة LED موفرة 12 وات', 'LED Lamp 12W', 'LED-12W', '6221002222222', 'تأسيس', 'abb']),
        validRow(['مفتاح', 'Switch', 'SW-1', '6221004444444', 'تأسيس', 'Philips']),
    ];

    post("/businesses/{$business->getKey()}/catalog/imports", [
        'file' => importFile($rows),
    ])->assertRedirect();

    $import = CatalogImport::query()->firstOrFail();
    expect($import->new_brands)->toBe(['ABB', 'Philips']);

    post("/businesses/{$business->getKey()}/catalog/imports/{$import->getKey()}/apply", [
        'duplicate_mode' => 'skip',
    ])->assertRedirect();

    $import->refresh();

    expect($import->created_brands)->toBe(['ABB', 'Philips'])
        ->and(Brand::query()->where('business_id', $business->getKey())->count())->toBe(2)
        ->and(Brand::query()->where('business_id', $business->getKey())->where('is_active', true)->count())->toBe(2);
});

it('auto-creates a missing category as active and lists it in the preview and summary', function () {
    [$business] = importBusiness();
    Storage::fake('local');

    post("/businesses/{$business->getKey()}/catalog/imports", [
        'file' => importFile([validRow([4 => 'لمبات ليد'])]),
    ])->assertRedirect();

    $import = CatalogImport::query()->firstOrFail();
    expect($import->new_categories)->toBe(['لمبات ليد']);

    post("/businesses/{$business->getKey()}/catalog/imports/{$import->getKey()}/apply", [
        'duplicate_mode' => 'skip',
    ])->assertRedirect();

    $import->refresh();
    $category = Category::query()->where('business_id', $business->getKey())->where('name_ar', 'لمبات ليد')->firstOrFail();

    expect($import->status)->toBe(CatalogImport::STATUS_COMPLETED)
        ->and($import->created_count)->toBe(1)
        ->and($import->created_categories)->toBe(['لمبات ليد'])
        ->and($category->status)->toBe(Category::STATUS_ACTIVE)
        ->and($category->parent_id)->toBeNull()
        ->and(Product::query()->where('business_id', $business->getKey())->firstOrFail()->category_id)->toBe($category->getKey());

    // The summary page shows the created category
    // (assertSee cannot match Arabic here: Inertia's
    // page JSON escapes it as \uXXXX in the HTML).
    get("/businesses/{$business->getKey()}/catalog/imports/{$import->getKey()}")->assertOk()->assertInertia(
        fn ($page) => $page
            ->component('Catalog/Import/Show')
            ->where('import.created_categories', ['لمبات ليد']),
    );
});

it('matches categories case-insensitively and trims spaces instead of creating duplicates', function () {
    [$business] = importBusiness();
    Storage::fake('local');
    $category = createCategory(['business_id' => $business->getKey(), 'name_ar' => 'كاميرات IP']);

    $rows = [
        validRow([4 => 'كاميرات ip']),
        validRow(['لمبة LED موفرة 12 وات', 'LED Lamp 12W', 'LED-12W', '6221002222222', 'كاميرات IP ']),
    ];

    post("/businesses/{$business->getKey()}/catalog/imports", [
        'file' => importFile($rows),
    ])->assertRedirect();

    $import = CatalogImport::query()->firstOrFail();
    expect($import->new_categories)->toBe([]);

    post("/businesses/{$business->getKey()}/catalog/imports/{$import->getKey()}/apply", [
        'duplicate_mode' => 'skip',
    ])->assertRedirect();

    $import->refresh();

    expect($import->status)->toBe(CatalogImport::STATUS_COMPLETED)
        ->and($import->created_count)->toBe(2)
        ->and($import->created_categories)->toBe([])
        ->and(Category::query()->where('business_id', $business->getKey())->count())->toBe(2)
        ->and(Product::query()->where('sku', 'LED-9W')->firstOrFail()->category_id)->toBe($category->getKey())
        ->and(Product::query()->where('sku', 'LED-12W')->firstOrFail()->category_id)->toBe($category->getKey());
});

it('lists distinct new categories in first-appearance order in the preview', function () {
    [$business] = importBusiness();
    Storage::fake('local');

    $rows = [
        validRow([4 => 'لمبات ليد']),
        validRow(['لمبة LED موفرة 12 وات', 'LED Lamp 12W', 'LED-12W', '6221002222222', 'لمبات ليد ']),
        validRow(['مفتاح', 'Switch', 'SW-1', '6221004444444', 'مفاتيح وبرايز']),
    ];

    post("/businesses/{$business->getKey()}/catalog/imports", [
        'file' => importFile($rows),
    ])->assertRedirect();

    $import = CatalogImport::query()->firstOrFail();
    expect($import->new_categories)->toBe(['لمبات ليد', 'مفاتيح وبرايز']);

    post("/businesses/{$business->getKey()}/catalog/imports/{$import->getKey()}/apply", [
        'duplicate_mode' => 'skip',
    ])->assertRedirect();

    $import->refresh();

    expect($import->created_categories)->toBe(['لمبات ليد', 'مفاتيح وبرايز'])
        ->and(Category::query()->where('business_id', $business->getKey())->count())->toBe(3)
        ->and(Category::query()->where('business_id', $business->getKey())->where('status', Category::STATUS_ACTIVE)->count())->toBe(3);
});

it('dispatches the apply as a queued job', function () {
    [$business] = importBusiness();
    Storage::fake('local');
    Queue::fake();

    post("/businesses/{$business->getKey()}/catalog/imports", [
        'file' => importFile([validRow()]),
    ])->assertRedirect();
    $import = CatalogImport::query()->firstOrFail();

    post("/businesses/{$business->getKey()}/catalog/imports/{$import->getKey()}/apply", [
        'duplicate_mode' => 'skip',
    ])->assertRedirect();

    Queue::assertPushed(ProcessCatalogImport::class, fn ($job) => $job->importId === $import->getKey());
});
