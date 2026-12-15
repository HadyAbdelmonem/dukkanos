<?php

declare(strict_types=1);

use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Actions\SetSupplierProductCodeAction;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Support\SupplierCodeMatcher;
use App\Modules\Identity\Models\User;
use App\Modules\Parties\Models\Supplier;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/** @return array{business: Business, owner: User, cable: Product, lamp: Product, supplier: Supplier, otherSupplier: Supplier} */
function matcherCatalogue(): array
{
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $category = createCategory(['business_id' => $business->getKey()]);
    $supplier = Supplier::factory()->create(['business_id' => $business->getKey()]);
    $otherSupplier = Supplier::factory()->create(['business_id' => $business->getKey()]);

    $cable = createProduct([
        'business_id' => $business->getKey(),
        'category_id' => $category->getKey(),
        'name_ar' => 'كابل كهرباء 16 مم',
        'sku' => 'CAB-16',
    ]);
    $lamp = createProduct([
        'business_id' => $business->getKey(),
        'category_id' => $category->getKey(),
        'name_ar' => 'لمبة LED موفرة 9 وات',
        'sku' => 'LED-9W',
    ]);

    app(SetSupplierProductCodeAction::class)(
        $cable, ['supplier_id' => $supplier->getKey(), 'supplier_code' => 'SUP-777', 'supplier_name' => 'كابل سويدي 16مم'], $owner,
    );
    app(SetSupplierProductCodeAction::class)(
        $lamp, ['supplier_id' => $supplier->getKey(), 'supplier_code' => 'SUP-888', 'supplier_name' => 'لمبه ليد 9 وات'], $owner,
    );

    return ['business' => $business, 'owner' => $owner, 'cable' => $cable, 'lamp' => $lamp, 'supplier' => $supplier, 'otherSupplier' => $otherSupplier];
}

it('matches a product by exact supplier code', function () {
    $c = matcherCatalogue();
    $matcher = new SupplierCodeMatcher;

    expect($matcher->findByCode($c['business'], $c['supplier']->getKey(), 'SUP-777')?->getKey())
        ->toBe($c['cable']->getKey())
        // Case-insensitive.
        ->and($matcher->findByCode($c['business'], $c['supplier']->getKey(), 'sup-777')?->getKey())
        ->toBe($c['cable']->getKey())
        // Unknown code: no guess.
        ->and($matcher->findByCode($c['business'], $c['supplier']->getKey(), 'SUP-999'))
        ->toBeNull();
});

it('does not match a code under the wrong supplier', function () {
    $c = matcherCatalogue();
    $matcher = new SupplierCodeMatcher;

    expect($matcher->findByCode($c['business'], $c['otherSupplier']->getKey(), 'SUP-777'))->toBeNull()
        // Without a supplier id, any supplier in the business matches.
        ->and($matcher->findByCode($c['business'], null, 'SUP-777')?->getKey())
        ->toBe($c['cable']->getKey());
});

it('finds name candidates by normalised tokens', function () {
    $c = matcherCatalogue();
    $matcher = new SupplierCodeMatcher;

    // ة → ه and Arabic-Indic digits are normalised on both sides.
    expect($matcher->findByName($c['business'], $c['supplier']->getKey(), 'كابل سويدي')->map(fn ($p) => $p->getKey())->all())
        ->toBe([$c['cable']->getKey()])
        ->and($matcher->findByName($c['business'], $c['supplier']->getKey(), 'لمبه ليد')->map(fn ($p) => $p->getKey())->all())
        ->toBe([$c['lamp']->getKey()])
        // AND: one token missing → no candidate.
        ->and($matcher->findByName($c['business'], $c['supplier']->getKey(), 'كابل لمبه')->map(fn ($p) => $p->getKey())->all())
        ->toBe([])
        // Wrong supplier → no candidate.
        ->and($matcher->findByName($c['business'], $c['otherSupplier']->getKey(), 'كابل سويدي')->map(fn ($p) => $p->getKey())->all())
        ->toBe([]);
});

it('never matches across tenants', function () {
    $c = matcherCatalogue();
    $otherBusiness = createBusinessFor($c['owner']);
    $matcher = new SupplierCodeMatcher;

    expect($matcher->findByCode($otherBusiness, $c['supplier']->getKey(), 'SUP-777'))->toBeNull()
        ->and($matcher->findByName($otherBusiness, $c['supplier']->getKey(), 'كابل سويدي')->all())->toBe([]);
});
