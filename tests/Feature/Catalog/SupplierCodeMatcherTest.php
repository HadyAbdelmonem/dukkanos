<?php

declare(strict_types=1);

use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Actions\SetSupplierProductCodeAction;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Support\SupplierCodeMatcher;
use App\Modules\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/** @return array{business: Business, owner: User, cable: Product, lamp: Product} */
function matcherCatalogue(): array
{
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $category = createCategory(['business_id' => $business->getKey()]);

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
        $cable, ['supplier_id' => 5, 'supplier_code' => 'SUP-777', 'supplier_name' => 'كابل سويدي 16مم'], $owner,
    );
    app(SetSupplierProductCodeAction::class)(
        $lamp, ['supplier_id' => 5, 'supplier_code' => 'SUP-888', 'supplier_name' => 'لمبه ليد 9 وات'], $owner,
    );

    return ['business' => $business, 'owner' => $owner, 'cable' => $cable, 'lamp' => $lamp];
}

it('matches a product by exact supplier code', function () {
    $c = matcherCatalogue();
    $matcher = new SupplierCodeMatcher;

    expect($matcher->findByCode($c['business'], 5, 'SUP-777')?->getKey())
        ->toBe($c['cable']->getKey())
        // Case-insensitive.
        ->and($matcher->findByCode($c['business'], 5, 'sup-777')?->getKey())
        ->toBe($c['cable']->getKey())
        // Unknown code: no guess.
        ->and($matcher->findByCode($c['business'], 5, 'SUP-999'))
        ->toBeNull();
});

it('does not match a code under the wrong supplier', function () {
    $c = matcherCatalogue();
    $matcher = new SupplierCodeMatcher;

    expect($matcher->findByCode($c['business'], 9, 'SUP-777'))->toBeNull()
        // Without a supplier id, any supplier in the business matches.
        ->and($matcher->findByCode($c['business'], null, 'SUP-777')?->getKey())
        ->toBe($c['cable']->getKey());
});

it('finds name candidates by normalised tokens', function () {
    $c = matcherCatalogue();
    $matcher = new SupplierCodeMatcher;

    // ة → ه and Arabic-Indic digits are normalised on both sides.
    expect($matcher->findByName($c['business'], 5, 'كابل سويدي')->map(fn ($p) => $p->getKey())->all())
        ->toBe([$c['cable']->getKey()])
        ->and($matcher->findByName($c['business'], 5, 'لمبه ليد')->map(fn ($p) => $p->getKey())->all())
        ->toBe([$c['lamp']->getKey()])
        // AND: one token missing → no candidate.
        ->and($matcher->findByName($c['business'], 5, 'كابل لمبه')->map(fn ($p) => $p->getKey())->all())
        ->toBe([])
        // Wrong supplier → no candidate.
        ->and($matcher->findByName($c['business'], 9, 'كابل سويدي')->map(fn ($p) => $p->getKey())->all())
        ->toBe([]);
});

it('never matches across tenants', function () {
    $c = matcherCatalogue();
    $otherBusiness = createBusinessFor($c['owner']);
    $matcher = new SupplierCodeMatcher;

    expect($matcher->findByCode($otherBusiness, 5, 'SUP-777'))->toBeNull()
        ->and($matcher->findByName($otherBusiness, 5, 'كابل سويدي')->all())->toBe([]);
});
