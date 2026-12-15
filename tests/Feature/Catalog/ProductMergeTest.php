<?php

declare(strict_types=1);

use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Actions\ArchiveProductAction;
use App\Modules\Catalog\Actions\SetSupplierProductCodeAction;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductAlias;
use App\Modules\Catalog\Models\SupplierProductCode;
use App\Modules\Catalog\Support\CatalogSearchService;
use App\Modules\Identity\Models\User;
use App\Modules\Parties\Models\Supplier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\post;

uses(RefreshDatabase::class);

/** @return array{business: Business, owner: User, survivor: Product, duplicate: Product, supplier: Supplier} */
function mergeCatalogue(): array
{
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);
    $category = createCategory(['business_id' => $business->getKey()]);

    $survivor = createProduct([
        'business_id' => $business->getKey(),
        'category_id' => $category->getKey(),
        'name_ar' => 'لمبة LED موفرة 9 وات',
        'name_en' => 'LED Lamp 9W',
        'sku' => 'LED-9W',
        'barcode' => '6221001111111',
    ]);
    $duplicate = createProduct([
        'business_id' => $business->getKey(),
        'category_id' => $category->getKey(),
        'name_ar' => 'لمبه ليد 9 وات',
        'name_en' => 'LED Bulb 9W',
        'sku' => 'LED-9X',
        'barcode' => '6221002222222',
    ]);

    app(SetSupplierProductCodeAction::class)(
        $duplicate, ['supplier_id' => $supplier->getKey(), 'supplier_code' => 'SUP-777', 'supplier_name' => 'لمبه ليد 9 وات'], $owner,
    );

    return ['business' => $business, 'owner' => $owner, 'survivor' => $survivor, 'duplicate' => $duplicate, 'supplier' => $supplier];
}

it('merges a duplicate: aliases redirect, codes move, duplicate archived', function () {
    $c = mergeCatalogue();

    post(
        "/businesses/{$c['business']->getKey()}/products/{$c['survivor']->getKey()}/merge/{$c['duplicate']->getKey()}",
        ['confirmed' => true],
    )->assertRedirect("/businesses/{$c['business']->getKey()}/products/{$c['survivor']->getKey()}");

    // The duplicate is archived, never deleted.
    expect($c['duplicate']->fresh()->status)->toBe(Product::STATUS_ARCHIVED)
        ->and($c['duplicate']->fresh()->exists)->toBeTrue()
        // Its names live on as aliases of the survivor.
        ->and(ProductAlias::query()->where('product_id', $c['survivor']->getKey())->pluck('alias')->all())
        ->toContain('لمبه ليد 9 وات')
        // Its supplier code moved to the survivor.
        ->and(SupplierProductCode::query()->where('product_id', $c['survivor']->getKey())->count())->toBe(1)
        ->and(SupplierProductCode::query()->where('product_id', $c['duplicate']->getKey())->count())->toBe(0)
        // The merge is audited.
        ->and(DB::table('audit_logs')->where('action', 'products.merged')->count())->toBe(1);

    // The old name finds the survivor in search; the old
    // barcode finds nothing (archived filter).
    $service = new CatalogSearchService;
    expect(collect($service->search($c['business'], 'لمبه ليد 9 وات', 50)->items())->map(fn ($p) => $p->getKey())->all())
        ->toBe([$c['survivor']->getKey()])
        ->and(collect($service->search($c['business'], '6221002222222', 50)->items())->map(fn ($p) => $p->getKey())->all())
        ->toBe([]);
});

it('refuses a merge without confirmation', function () {
    $c = mergeCatalogue();

    post(
        "/businesses/{$c['business']->getKey()}/products/{$c['survivor']->getKey()}/merge/{$c['duplicate']->getKey()}",
        [],
    )->assertSessionHasErrors('confirmed');

    expect($c['duplicate']->fresh()->status)->toBe(Product::STATUS_ACTIVE);
});

it('refuses self-merge, archived products and cross-business merges', function () {
    $c = mergeCatalogue();

    // Self-merge.
    post(
        "/businesses/{$c['business']->getKey()}/products/{$c['survivor']->getKey()}/merge/{$c['survivor']->getKey()}",
        ['confirmed' => true],
    )->assertSessionHasErrors('duplicate');

    // Archived duplicate.
    app(ArchiveProductAction::class)($c['duplicate'], $c['owner']);
    post(
        "/businesses/{$c['business']->getKey()}/products/{$c['survivor']->getKey()}/merge/{$c['duplicate']->getKey()}",
        ['confirmed' => true],
    )->assertSessionHasErrors('duplicate');

    // Foreign duplicate.
    $otherBusiness = createBusinessFor($c['owner']);
    $foreign = createProduct([
        'business_id' => $otherBusiness->getKey(),
        'category_id' => createCategory(['business_id' => $otherBusiness->getKey()])->getKey(),
        'sku' => 'FOR-1',
    ]);
    post(
        "/businesses/{$c['business']->getKey()}/products/{$c['survivor']->getKey()}/merge/{$foreign->getKey()}",
        ['confirmed' => true],
    )->assertNotFound();
});

it('skips a supplier code that conflicts on the survivor', function () {
    $c = mergeCatalogue();

    // The survivor already has this (supplier, code) — created
    // directly, because the Action would (rightly) refuse to
    // set it on a second product.
    createSupplierProductCode([
        'business_id' => $c['business']->getKey(),
        'product_id' => $c['survivor']->getKey(),
        'supplier_id' => $c['supplier']->getKey(),
        'supplier_code' => 'SUP-777',
    ]);

    post(
        "/businesses/{$c['business']->getKey()}/products/{$c['survivor']->getKey()}/merge/{$c['duplicate']->getKey()}",
        ['confirmed' => true],
    )->assertRedirect();

    expect(SupplierProductCode::query()->where('product_id', $c['survivor']->getKey())->count())->toBe(1)
        ->and($c['duplicate']->fresh()->status)->toBe(Product::STATUS_ARCHIVED);
});

it('forbids merging for a cashier', function () {
    $c = mergeCatalogue();
    $cashier = createUser();
    addMemberWithRole($cashier, $c['business'], 'cashier');

    actingAs($cashier);

    post(
        "/businesses/{$c['business']->getKey()}/products/{$c['survivor']->getKey()}/merge/{$c['duplicate']->getKey()}",
        ['confirmed' => true],
    )->assertForbidden();
});
