<?php

declare(strict_types=1);

use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Actions\AddProductAliasAction;
use App\Modules\Catalog\Actions\SetProductAttributeAction;
use App\Modules\Catalog\Actions\SetSupplierProductCodeAction;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Support\CatalogSearchService;
use App\Modules\Identity\Models\User;
use App\Modules\Parties\Models\Supplier;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\get;

uses(RefreshDatabase::class);

/**
 * A searchable catalogue (E3.7): products whose names, aliases,
 * brands, categories and attributes exercise the normaliser,
 * the token AND, and the ranking.
 *
 * @return array{business: Business, owner: User, lamp: Product, breaker: Product, cable: Product, socket: Product, doubleSocket: Product, cableWire: Product, supplier: Supplier}
 */
function searchCatalogue(): array
{
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $businessId = $business->getKey();
    $supplier = Supplier::factory()->create(['business_id' => $businessId]);

    $lighting = createCategory(['business_id' => $businessId, 'name_ar' => 'إنارة وديكور']);
    $wiring = createCategory(['business_id' => $businessId, 'name_ar' => 'تأسيس كهرباء']);
    $brand = createBrand(['business_id' => $businessId, 'name' => 'Philips']);

    $lamp = createProduct([
        'business_id' => $businessId,
        'category_id' => $lighting->getKey(),
        'brand_id' => $brand->getKey(),
        'name_ar' => 'لمبة LED موفرة 9 وات',
        'sku' => 'LED-9W',
        'barcode' => '6221001111111',
    ]);
    app(AddProductAliasAction::class)(
        $lamp, 'لمبه', $owner,
    );
    app(SetProductAttributeAction::class)(
        $lamp, ['attribute_name' => 'اللون', 'attribute_type' => 'text', 'attribute_value' => 'أبيض'], $owner,
    );

    $breaker = createProduct([
        'business_id' => $businessId,
        'category_id' => $wiring->getKey(),
        'name_ar' => 'قاطع ٣٢ أمبير',
        'sku' => 'BRK-32',
        'barcode' => '6221002222222',
    ]);
    app(AddProductAliasAction::class)(
        $breaker, 'قاطع كهربا', $owner,
    );

    $cable = createProduct([
        'business_id' => $businessId,
        'category_id' => $wiring->getKey(),
        'name_ar' => 'كابل كهرباء 2.5 مم',
        'sku' => 'CAB-2.5',
        'barcode' => '6221003333333',
    ]);

    $socket = createProduct([
        'business_id' => $businessId,
        'category_id' => $wiring->getKey(),
        'name_ar' => 'فيشة جدارية',
        'sku' => 'SOC-1',
        'barcode' => '6221004444444',
    ]);
    app(AddProductAliasAction::class)(
        $socket, 'بريزة', $owner,
    );

    $doubleSocket = createProduct([
        'business_id' => $businessId,
        'category_id' => $wiring->getKey(),
        'name_ar' => 'بريزة مزدوجة',
        'sku' => 'SOC-2',
        'barcode' => '6221005555555',
    ]);

    $cableWire = createProduct([
        'business_id' => $businessId,
        'category_id' => $wiring->getKey(),
        'name_ar' => 'سلك كابلات',
        'sku' => 'WIRE-1',
        'barcode' => '6221006666666',
    ]);

    return [
        'business' => $business,
        'owner' => $owner,
        'lamp' => $lamp->fresh(),
        'breaker' => $breaker->fresh(),
        'supplier' => $supplier,
        'cable' => $cable->fresh(),
        'socket' => $socket->fresh(),
        'doubleSocket' => $doubleSocket->fresh(),
        'cableWire' => $cableWire->fresh(),
    ];
}

/** @return array<int, int> */
function searchIds(Business $business, string $query): array
{
    $service = new CatalogSearchService;

    return collect($service->search($business, $query, 50)->items())
        ->map(fn ($p) => $p->getKey())
        ->all();
}

it('finds products through Appendix B normalisation (E3.7)', function () {
    $c = searchCatalogue();
    $business = $c['business'];

    // ة → ه: "لمبه" finds "لمبة".
    expect(searchIds($business, 'لمبه'))->toContain($c['lamp']->getKey())
        // Arabic-Indic digits: "32" finds "٣٢".
        ->and(searchIds($business, '32 امبير'))->toContain($c['breaker']->getKey())
        // Decimal token: "2.5" finds "2.5 مم".
        ->and(searchIds($business, '2.5'))->toContain($c['cable']->getKey())
        // Arabic-Indic decimal: "٢.٥" finds the same product.
        ->and(searchIds($business, '٢.٥'))->toContain($c['cable']->getKey());
});

it('matches aliases (E3.7)', function () {
    $c = searchCatalogue();
    $business = $c['business'];

    expect(searchIds($business, 'بريزة'))->toContain($c['socket']->getKey())
        ->and(searchIds($business, 'قاطع كهربا'))->toContain($c['breaker']->getKey());
});

it('matches multi-word queries order-independently (E3.7)', function () {
    $c = searchCatalogue();
    $business = $c['business'];

    expect(searchIds($business, 'امبير قاطع'))->toContain($c['breaker']->getKey())
        ->and(searchIds($business, 'قاطع امبير'))->toContain($c['breaker']->getKey())
        // Mixed Arabic/English.
        ->and(searchIds($business, 'LED لمبة'))->toContain($c['lamp']->getKey())
        // AND: both tokens required — "قاطع لمبة" matches nothing.
        ->and(searchIds($business, 'قاطع لمبة'))->toBe([]);
});

it('matches by prefix and substring (E3.7)', function () {
    $c = searchCatalogue();
    $business = $c['business'];

    expect(searchIds($business, 'لمب'))->toContain($c['lamp']->getKey())
        ->and(searchIds($business, 'كهرب'))->toContain($c['cable']->getKey());
});

it('ranks exact barcode, SKU, alias, prefix, contains (E3.7)', function () {
    $c = searchCatalogue();
    $business = $c['business'];

    // Exact barcode: only the cable matches.
    expect(searchIds($business, '6221003333333'))->toBe([$c['cable']->getKey()])
        // Exact SKU (case-insensitive): only the cable matches.
        ->and(searchIds($business, 'cab-2.5'))->toBe([$c['cable']->getKey()])
        // Exact alias (rank 2) before name prefix (rank 3).
        ->and(searchIds($business, 'بريزة'))->toBe([
            $c['socket']->getKey(), $c['doubleSocket']->getKey(),
        ])
        // Prefix (cable: search_text starts with "كابل") before
        // contains (cableWire: "كابلات" is a substring).
        ->and(searchIds($business, 'كاب'))->toBe([
            $c['cable']->getKey(), $c['cableWire']->getKey(),
        ]);
});

it('finds products by brand, category and attribute values (E3.7)', function () {
    $c = searchCatalogue();
    $business = $c['business'];

    expect(searchIds($business, 'Philips'))->toBe([$c['lamp']->getKey()])
        ->and(searchIds($business, 'تأسيس'))->toContain($c['breaker']->getKey(), $c['cable']->getKey())
        ->and(searchIds($business, 'أبيض'))->toBe([$c['lamp']->getKey()]);
});

it('finds products by supplier code (E3.7)', function () {
    $c = searchCatalogue();
    $business = $c['business'];

    app(SetSupplierProductCodeAction::class)(
        $c['cable'], ['supplier_id' => $c['supplier']->getKey(), 'supplier_code' => 'SUP-777'], $c['owner'],
    );

    expect(searchIds($business, 'SUP-777'))->toBe([$c['cable']->getKey()]);
});

it('treats wildcards and empty queries safely', function () {
    $c = searchCatalogue();
    $business = $c['business'];

    expect(searchIds($business, '%'))->toBe([])
        ->and(searchIds($business, '_'))->toBe([])
        ->and(searchIds($business, ''))->toBe([])
        ->and(searchIds($business, 'كابل%'))->toContain($c['cable']->getKey());
});

it('serves the search page over HTTP', function () {
    $c = searchCatalogue();
    $business = $c['business'];

    get("/businesses/{$business->getKey()}/search?q=لمبه")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Catalog/Search/Index')
            ->where('query', 'لمبه')
            ->has('results.data', 1));
});
