<?php

declare(strict_types=1);

use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Models\CableRoll;
use App\Modules\Catalog\Models\LabelTemplate;
use App\Modules\Catalog\Models\PriceList;
use App\Modules\Catalog\Models\TaxRate;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Parties\Models\Supplier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\delete;
use function Pest\Laravel\get;
use function Pest\Laravel\patch;
use function Pest\Laravel\post;
use function Pest\Laravel\put;

uses(RefreshDatabase::class);

/** @return array{0: Business, 1: User} */
function batchDBusiness(): array
{
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);

    return [$business, $owner];
}

it('respects the chosen warehouse_id for a cable roll and rejects a foreign warehouse', function () {
    [$business, $owner] = batchDBusiness();
    $branch = createBranch(['business_id' => $business->getKey()]);
    $first = Warehouse::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $branch->getKey(),
        'name' => 'المخزن الأول',
    ]);
    $second = Warehouse::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $branch->getKey(),
        'name' => 'المخزن الثاني',
    ]);
    $category = createCategory(['business_id' => $business->getKey()]);
    $product = createProduct([
        'business_id' => $business->getKey(),
        'category_id' => $category->getKey(),
        'sku' => 'ROLL-D-1',
    ]);
    $supplier = Supplier::factory()->create([
        'business_id' => $business->getKey(),
        'name' => 'مورد الكابلات',
    ]);

    get("/businesses/{$business->getKey()}/catalog/cable-rolls/create")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('warehouses', 2));

    post("/businesses/{$business->getKey()}/catalog/cable-rolls", [
        'product_id' => $product->getKey(),
        'barcode' => '6221009999999',
        'original_length_m' => '100.000',
        'total_cost' => '2500.0000',
        'supplier_id' => $supplier->getKey(),
        'warehouse_id' => $second->getKey(),
    ])->assertRedirect();

    $roll = CableRoll::query()->firstOrFail();
    expect($roll->warehouse_id)->toBe($second->getKey())
        ->and($roll->warehouse_id)->not->toBe($first->getKey());

    // Index search by barcode, show carries the supplier name.
    get("/businesses/{$business->getKey()}/catalog/cable-rolls?q=6221009999999")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('rolls.data', 1)
            ->where('rolls.data.0.barcode', '6221009999999')
            ->where('rolls.data.0.cost_per_meter', '25.0000'));
    get("/businesses/{$business->getKey()}/catalog/cable-rolls?q=ROLL-0001")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('rolls.data', 1));
    get("/businesses/{$business->getKey()}/catalog/cable-rolls/{$roll->getKey()}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('roll.supplier_name', 'مورد الكابلات')
            ->where('canChangeStatus', true));

    // A warehouse from another business is a validation error,
    // never a silent fallback to the first warehouse.
    $otherOwner = createUser();
    $other = createBusinessFor($otherOwner);
    $otherBranch = createBranch(['business_id' => $other->getKey()]);
    $foreign = Warehouse::factory()->create([
        'business_id' => $other->getKey(),
        'branch_id' => $otherBranch->getKey(),
    ]);
    actingAs($owner);
    post("/businesses/{$business->getKey()}/catalog/cable-rolls", [
        'product_id' => $product->getKey(),
        'original_length_m' => '10.000',
        'total_cost' => '100.0000',
        'warehouse_id' => $foreign->getKey(),
    ])->assertSessionHasErrors('warehouse_id');
    expect(CableRoll::query()->count())->toBe(1);
});

it('prints a cable roll label through the label template infra', function () {
    [$business] = batchDBusiness();
    $category = createCategory(['business_id' => $business->getKey()]);
    $product = createProduct([
        'business_id' => $business->getKey(),
        'category_id' => $category->getKey(),
        'name_ar' => 'كابل ملصق',
        'sku' => 'ROLL-D-2',
    ]);
    post("/businesses/{$business->getKey()}/catalog/cable-rolls", [
        'product_id' => $product->getKey(),
        'original_length_m' => '50.000',
        'total_cost' => '500.0000',
    ])->assertRedirect();
    $roll = CableRoll::query()->firstOrFail();

    get("/businesses/{$business->getKey()}/catalog/labels/print?roll_id={$roll->getKey()}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Catalog/Labels/Print')
            ->has('labels', 1)
            ->where('labels.0.sku', $roll->roll_code)
            ->where('labels.0.barcode_value', $roll->roll_code));
});

it('stores label template display options and default on create and update', function () {
    [$business] = batchDBusiness();
    get("/businesses/{$business->getKey()}/catalog/labels")->assertOk();

    post("/businesses/{$business->getKey()}/catalog/labels", [
        'name' => 'ملصق مخصص',
        'width_mm' => '60.0',
        'height_mm' => '40.0',
        'columns' => 2,
        'show_name' => false,
        'show_price' => true,
        'show_sku' => false,
        'is_default' => true,
    ])->assertRedirect();

    $template = LabelTemplate::query()
        ->where('business_id', $business->getKey())
        ->where('name', 'ملصق مخصص')
        ->firstOrFail();
    expect($template->show_name)->toBeFalse()
        ->and($template->show_price)->toBeTrue()
        ->and($template->show_sku)->toBeFalse()
        ->and($template->is_default)->toBeTrue()
        ->and(LabelTemplate::query()
            ->where('business_id', $business->getKey())
            ->where('is_default', true)
            ->count())->toBe(1);

    patch("/businesses/{$business->getKey()}/catalog/labels/{$template->getKey()}", [
        'name' => 'ملصق مخصص ٢',
        'width_mm' => '60.0',
        'height_mm' => '40.0',
        'columns' => 2,
        'show_name' => true,
        'show_price' => false,
        'show_sku' => true,
        'is_default' => true,
    ])->assertRedirect();
    $template->refresh();
    expect($template->show_name)->toBeTrue()
        ->and($template->show_price)->toBeFalse()
        ->and($template->show_sku)->toBeTrue();

    // Deleting the default is refused; a non-default deletes.
    delete("/businesses/{$business->getKey()}/catalog/labels/{$template->getKey()}")
        ->assertSessionHasErrors('template');
    $other = LabelTemplate::query()
        ->where('business_id', $business->getKey())
        ->where('is_default', false)
        ->firstOrFail();
    delete("/businesses/{$business->getKey()}/catalog/labels/{$other->getKey()}")
        ->assertRedirect();
    expect(LabelTemplate::query()->find($other->getKey()))->toBeNull();
});

it('search results carry category, available stock, retail price and status', function () {
    [$business] = batchDBusiness();
    $branch = createBranch(['business_id' => $business->getKey()]);
    $warehouse = Warehouse::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $branch->getKey(),
    ]);
    $category = createCategory([
        'business_id' => $business->getKey(),
        'name_ar' => 'إنارة وديكور',
    ]);
    $product = createProduct([
        'business_id' => $business->getKey(),
        'category_id' => $category->getKey(),
        'name_ar' => 'لمبة بحث دفعة',
        'sku' => 'SEARCH-D-1',
    ]);
    $unit = createUnit(['business_id' => $business->getKey(), 'name_ar' => 'قطعة']);
    assignUnit($product, $unit, 'base', '1');
    $retail = PriceList::query()
        ->where('business_id', $business->getKey())
        ->where('name', 'Retail')
        ->firstOrFail();
    createProductPrice([
        'business_id' => $business->getKey(),
        'product_id' => $product->getKey(),
        'unit_id' => $unit->getKey(),
        'price_list_id' => $retail->getKey(),
        'price' => '42.5000',
    ]);
    StockBalance::factory()->create([
        'business_id' => $business->getKey(),
        'warehouse_id' => $warehouse->getKey(),
        'product_id' => $product->getKey(),
        'variant_id' => null,
        'variant_key' => 0,
        'on_hand' => '12.000',
        'reserved' => '3.000',
    ]);

    get("/businesses/{$business->getKey()}/search?q=".urlencode('لمبة بحث'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Catalog/Search/Index')
            ->has('results.data', 1)
            ->where('results.data.0.category_name', 'إنارة وديكور')
            ->where('results.data.0.stock_available', '9.000')
            ->where('results.data.0.price', '42.5000')
            ->where('results.data.0.status', 'active'));
});

it('deactivates a tax rate', function () {
    [$business] = batchDBusiness();
    post("/businesses/{$business->getKey()}/catalog/tax/rates", [
        'name' => 'قيمة مضافة',
        'rate' => '14',
        'effective_from' => '2026-01-01',
    ])->assertRedirect();
    $rate = TaxRate::query()->firstOrFail();
    expect($rate->is_active)->toBeTrue();

    post("/businesses/{$business->getKey()}/catalog/tax/rates/{$rate->getKey()}/deactivate")
        ->assertRedirect();
    expect($rate->fresh()->is_active)->toBeFalse();

    get("/businesses/{$business->getKey()}/catalog/tax")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('rates.0.is_active', false));
});

it('bulk price preview filters by price list and history shows executor and reason', function () {
    [$business, $owner] = batchDBusiness();
    $category = createCategory(['business_id' => $business->getKey()]);
    $product = createProduct([
        'business_id' => $business->getKey(),
        'category_id' => $category->getKey(),
        'sku' => 'BULK-D-1',
    ]);
    $unit = createUnit(['business_id' => $business->getKey()]);
    $retail = PriceList::query()
        ->where('business_id', $business->getKey())
        ->where('name', 'Retail')
        ->firstOrFail();
    $wholesale = createPriceList(['business_id' => $business->getKey(), 'name' => 'Wholesale']);
    createProductPrice([
        'business_id' => $business->getKey(),
        'product_id' => $product->getKey(),
        'unit_id' => $unit->getKey(),
        'price_list_id' => $retail->getKey(),
        'price' => '100.0000',
    ]);
    createProductPrice([
        'business_id' => $business->getKey(),
        'product_id' => $product->getKey(),
        'unit_id' => $unit->getKey(),
        'price_list_id' => $wholesale->getKey(),
        'price' => '80.0000',
    ]);

    post("/businesses/{$business->getKey()}/bulk-prices/preview", [
        'price_list_id' => $retail->getKey(),
        'mode' => 'percentage',
        'amount' => '10',
        'rounding_step' => '0.5',
    ])->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('preview', 1)
            ->where('preview.0.price_list_name', 'Retail')
            ->where('preview.0.new_price', '110.0000'));

    post("/businesses/{$business->getKey()}/bulk-prices/apply", [
        'price_list_id' => $retail->getKey(),
        'mode' => 'percentage',
        'amount' => '10',
        'rounding_step' => '0.5',
        'reason' => 'زيادة موسمية',
    ])->assertRedirect();

    get("/businesses/{$business->getKey()}/bulk-prices")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('priceLists', 2)
            ->has('batches', 1)
            ->where('batches.0.executor_name', $owner->name)
            ->where('batches.0.reason', 'زيادة موسمية')
            ->where('batches.0.changes', 1));
});

it('categories index shows parent, depth and children count, and edit reactivates', function () {
    [$business] = batchDBusiness();
    $parent = createCategory(['business_id' => $business->getKey(), 'name_ar' => 'أب دفعة']);
    $child = createCategory([
        'business_id' => $business->getKey(),
        'name_ar' => 'ابن دفعة',
        'parent_id' => $parent->getKey(),
        'status' => 'archived',
    ]);

    get("/businesses/{$business->getKey()}/categories?q=".urlencode('ابن'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('categories.data', 1)
            ->where('categories.data.0.parent_name', 'أب دفعة')
            ->where('categories.data.0.depth', 1)
            ->where('categories.data.0.status', 'archived'));

    get("/businesses/{$business->getKey()}/categories")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('categories.data.0.children_count', 1));

    patch("/businesses/{$business->getKey()}/categories/{$child->getKey()}", [
        'status' => 'active',
    ])->assertRedirect();
    expect($child->fresh()->status)->toBe('active');
});

it('brands index searches and filters by status, and edit uploads a logo', function () {
    Storage::fake('public');
    [$business] = batchDBusiness();
    $active = createBrand([
        'business_id' => $business->getKey(),
        'name' => 'ماركة نشطة د',
        'is_active' => true,
    ]);
    createBrand([
        'business_id' => $business->getKey(),
        'name' => 'ماركة مؤرشفة د',
        'is_active' => false,
    ]);

    get("/businesses/{$business->getKey()}/brands?status=archived")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('brands.data', 1)
            ->where('brands.data.0.name', 'ماركة مؤرشفة د'));
    get("/businesses/{$business->getKey()}/brands?q=".urlencode('نشطة'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('brands.data', 1));

    patch("/businesses/{$business->getKey()}/brands/{$active->getKey()}", [
        'name' => 'ماركة نشطة د',
        'is_active' => true,
        'logo' => UploadedFile::fake()->image('logo.png', 40, 40),
    ])->assertRedirect();

    $active->refresh();
    expect($active->logo_path)->not->toBeNull();
    Storage::disk('public')->assertExists($active->logo_path);

    get("/businesses/{$business->getKey()}/brands/{$active->getKey()}/edit")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('brand.logo_url', Storage::url($active->logo_path)));
});

it('price list edit reactivates an archived list', function () {
    [$business] = batchDBusiness();
    $list = createPriceList([
        'business_id' => $business->getKey(),
        'name' => 'قائمة مؤرشفة د',
        'status' => 'archived',
    ]);

    put("/businesses/{$business->getKey()}/price-lists/{$list->getKey()}", [
        'status' => 'active',
    ])->assertRedirect();
    expect($list->fresh()->status)->toBe('active');
});

it('warehouses index shows branch and filters, units index searches', function () {
    [$business] = batchDBusiness();
    $branch = createBranch([
        'business_id' => $business->getKey(),
        'name_ar' => 'فرع دفعة',
    ]);
    Warehouse::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $branch->getKey(),
        'name' => 'مخزن دفعة',
    ]);
    Warehouse::factory()->create([
        'business_id' => $business->getKey(),
        'branch_id' => $branch->getKey(),
        'name' => 'مخزن آخر',
        'status' => 'archived',
    ]);

    get("/businesses/{$business->getKey()}/warehouses?status=active&q=".urlencode('دفعة'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('warehouses.data', 1)
            ->where('warehouses.data.0.branch_name', 'فرع دفعة'));

    createUnit(['business_id' => $business->getKey(), 'name_ar' => 'متر دفعة', 'symbol' => 'MD']);
    createUnit(['business_id' => $business->getKey(), 'name_ar' => 'قطعة أخرى', 'symbol' => 'PC']);
    get("/businesses/{$business->getKey()}/units?q=MD")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('units.data', 1)
            ->where('units.data.0.symbol', 'MD'));
});
