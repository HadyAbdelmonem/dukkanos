<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

use App\Modules\Business\Models\Business;
use App\Modules\Business\Support\RoleTemplates;
use App\Modules\Catalog\Models\PriceList;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\TaxRate;
use App\Modules\Catalog\Models\Unit;
use App\Modules\Identity\Models\User;
use App\Modules\Parties\Models\Customer;
use App\Modules\Parties\Models\CustomerGroup;
use Brick\Math\BigDecimal;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\postJson;

/**
 * A business with a standard-class product
 * priced 10.00 a piece (and 200.00 a carton)
 * in the seeded Retail list, and a 14% tax
 * rate in force since 2026-01-01.
 *
 * @return array{0: Business, 1: User, 2: Product, 3: Unit, 4: Unit, 5: PriceList}
 */
function pricingBusiness(): array
{
    [$product, $piece, $carton] = conversionProduct();
    $business = $product->business;
    $owner = auth()->user();

    $product->update(['tax_class' => 'standard']);

    TaxRate::create([
        'business_id' => $business->getKey(),
        'name' => 'ضريبة 14%',
        'rate' => '14',
        'effective_from' => '2026-01-01',
        'effective_to' => null,
    ]);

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
    createProductPrice([
        'business_id' => $business->getKey(),
        'product_id' => $product->getKey(),
        'unit_id' => $carton->getKey(),
        'price_list_id' => $retail->getKey(),
        'price' => '200.0000',
    ]);

    return [$business, $owner, $product, $piece, $carton, $retail];
}

/** @return array{0: Product, 1: Unit} */
function pricingProduct(Business $business, PriceList $list, string $taxClass, string $price): array
{
    $product = createProduct(['business_id' => $business->getKey(), 'tax_class' => $taxClass]);
    $unit = createUnit(['business_id' => $business->getKey(), 'name_ar' => 'قطعة '.$product->getKey(), 'precision' => 0]);
    assignUnit($product, $unit, 'base', '1');

    createProductPrice([
        'business_id' => $business->getKey(),
        'product_id' => $product->getKey(),
        'unit_id' => $unit->getKey(),
        'price_list_id' => $list->getKey(),
        'price' => $price,
    ]);

    return [$product, $unit];
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function previewPayload(Product $product, Unit $unit, array $overrides = []): array
{
    return array_merge([
        'lines' => [[
            'product_id' => $product->getKey(),
            'unit_id' => $unit->getKey(),
            'unit_quantity' => '2',
        ]],
    ], $overrides);
}

it('prices a line from the default list and sums exactly', function () {
    [$business, $owner, $product, $piece, $carton, $retail] = pricingBusiness();

    // 2 pieces × 10.00 = 20.00 net, 14% VAT 2.80, total 22.80.
    postJson("/businesses/{$business->getKey()}/sales/pricing/preview", previewPayload($product, $piece))
        ->assertOk()
        ->assertJsonPath('price_list.id', $retail->getKey())
        ->assertJsonPath('lines.0.unit_price', '10.0000')
        ->assertJsonPath('lines.0.gross', '20.0000')
        ->assertJsonPath('lines.0.net', '20.0000')
        ->assertJsonPath('lines.0.tax', '2.8000')
        ->assertJsonPath('lines.0.tax_class', 'standard')
        ->assertJsonPath('lines.0.line_total', '22.8000')
        ->assertJsonPath('gross_total', '20.0000')
        ->assertJsonPath('net_total', '20.0000')
        ->assertJsonPath('tax_total', '2.8000')
        ->assertJsonPath('total', '22.8000');
});

it('ignores a forged client price, discount, tax amount and total (E8.1)', function () {
    [$business, $owner, $product, $piece, $carton, $retail] = pricingBusiness();

    $payload = previewPayload($product, $piece);
    $payload['lines'][0]['unit_price'] = '1.0000';
    $payload['lines'][0]['tax_amount'] = '0.0000';
    $payload['lines'][0]['line_total'] = '1.0000';
    $payload['total'] = '1.0000';
    $payload['lines'][0]['discount_percent'] = '0';

    // The server recomputes from its own
    // price list: the forged 1.00 changes
    // nothing.
    postJson("/businesses/{$business->getKey()}/sales/pricing/preview", $payload)
        ->assertOk()
        ->assertJsonPath('lines.0.unit_price', '10.0000')
        ->assertJsonPath('lines.0.line_total', '22.8000')
        ->assertJsonPath('total', '22.8000');
});

it('resolves the list customer, then group, then default', function () {
    [$business, $owner, $product, $piece, $carton, $retail] = pricingBusiness();

    $wholesale = createPriceList(['business_id' => $business->getKey(), 'name' => 'Wholesale', 'status' => 'active']);
    $vip = createPriceList(['business_id' => $business->getKey(), 'name' => 'VIP', 'status' => 'active']);

    createProductPrice([
        'business_id' => $business->getKey(),
        'product_id' => $product->getKey(),
        'unit_id' => $piece->getKey(),
        'price_list_id' => $wholesale->getKey(),
        'price' => '8.0000',
    ]);
    createProductPrice([
        'business_id' => $business->getKey(),
        'product_id' => $product->getKey(),
        'unit_id' => $piece->getKey(),
        'price_list_id' => $vip->getKey(),
        'price' => '7.0000',
    ]);

    $group = CustomerGroup::factory()->create([
        'business_id' => $business->getKey(),
        'default_price_list_id' => $wholesale->getKey(),
    ]);
    $groupCustomer = Customer::factory()->create([
        'business_id' => $business->getKey(),
        'group_id' => $group->getKey(),
    ]);
    $vipCustomer = Customer::factory()->create([
        'business_id' => $business->getKey(),
        'group_id' => $group->getKey(),
        'default_price_list_id' => $vip->getKey(),
    ]);
    $plainCustomer = Customer::factory()->create(['business_id' => $business->getKey()]);

    // The customer's own list wins over the group list.
    postJson("/businesses/{$business->getKey()}/sales/pricing/preview", previewPayload($product, $piece, ['customer_id' => $vipCustomer->getKey()]))
        ->assertOk()
        ->assertJsonPath('price_list.id', $vip->getKey())
        ->assertJsonPath('lines.0.unit_price', '7.0000');

    // The group list wins over the default list.
    postJson("/businesses/{$business->getKey()}/sales/pricing/preview", previewPayload($product, $piece, ['customer_id' => $groupCustomer->getKey()]))
        ->assertOk()
        ->assertJsonPath('price_list.id', $wholesale->getKey())
        ->assertJsonPath('lines.0.unit_price', '8.0000');

    // No customer list and no group list: the default list.
    postJson("/businesses/{$business->getKey()}/sales/pricing/preview", previewPayload($product, $piece, ['customer_id' => $plainCustomer->getKey()]))
        ->assertOk()
        ->assertJsonPath('price_list.id', $retail->getKey())
        ->assertJsonPath('lines.0.unit_price', '10.0000');

    // An archived customer list falls through to the group list.
    $vip->update(['status' => PriceList::STATUS_ARCHIVED]);
    postJson("/businesses/{$business->getKey()}/sales/pricing/preview", previewPayload($product, $piece, ['customer_id' => $vipCustomer->getKey()]))
        ->assertOk()
        ->assertJsonPath('price_list.id', $wholesale->getKey())
        ->assertJsonPath('lines.0.unit_price', '8.0000');
});

it('applies the best quantity break at or below the line quantity', function () {
    [$business, $owner, $product, $piece, $carton, $retail] = pricingBusiness();

    createProductPrice([
        'business_id' => $business->getKey(),
        'product_id' => $product->getKey(),
        'unit_id' => $piece->getKey(),
        'price_list_id' => $retail->getKey(),
        'price' => '9.0000',
        'min_quantity' => '10',
    ]);

    // 9 pieces: below the break, the 10.00 row applies.
    postJson("/businesses/{$business->getKey()}/sales/pricing/preview", previewPayload($product, $piece, [
        'lines' => [[
            'product_id' => $product->getKey(),
            'unit_id' => $piece->getKey(),
            'unit_quantity' => '9',
        ]],
    ]))
        ->assertOk()
        ->assertJsonPath('lines.0.unit_price', '10.0000');

    // 10 pieces: the break row applies (9.00).
    postJson("/businesses/{$business->getKey()}/sales/pricing/preview", previewPayload($product, $piece, [
        'lines' => [[
            'product_id' => $product->getKey(),
            'unit_id' => $piece->getKey(),
            'unit_quantity' => '10',
        ]],
    ]))
        ->assertOk()
        ->assertJsonPath('lines.0.unit_price', '9.0000')
        ->assertJsonPath('lines.0.gross', '90.0000');
});

it('applies line and invoice discounts and keeps the exact sum', function () {
    [$business, $owner, $product, $piece, $carton, $retail] = pricingBusiness();

    // 2 × 10.00 = 20.00, 10% line discount → 18.00,
    // 10% invoice discount → 1.80, taxable 16.20,
    // VAT 2.27 (16.20 × 14% = 2.268 → 2.27), total 18.47.
    postJson("/businesses/{$business->getKey()}/sales/pricing/preview", previewPayload($product, $piece, [
        'invoice_discount_percent' => '10',
        'lines' => [[
            'product_id' => $product->getKey(),
            'unit_id' => $piece->getKey(),
            'unit_quantity' => '2',
            'discount_percent' => '10',
        ]],
    ]))
        ->assertOk()
        ->assertJsonPath('lines.0.line_discount', '2.0000')
        ->assertJsonPath('lines.0.allocated_invoice_discount', '1.8000')
        ->assertJsonPath('lines.0.net', '16.2000')
        ->assertJsonPath('lines.0.tax', '2.2700')
        ->assertJsonPath('lines.0.line_total', '18.4700')
        ->assertJsonPath('invoice_discount_total', '1.8000')
        ->assertJsonPath('total', '18.4700');
});

it('allocates an odd-cent invoice discount pro-rata with the remainder on the largest line (E8.2)', function () {
    [$business, $owner, $product, $piece, $carton, $retail] = pricingBusiness();

    [$exemptProduct, $exemptUnit] = pricingProduct($business, $retail, 'exempt', '7.3300');
    [$inclusiveProduct, $inclusiveUnit] = pricingProduct($business, $retail, 'standard', '114.0000');

    // Line 1: 3 × 10.00 = 30.00 exclusive, standard.
    // Line 2: 3 × 7.33 = 21.99 exclusive, exempt.
    // Line 3: 1 × 114.00 = 114.00 inclusive, standard.
    // Discounted grosses sum 165.99; a 7.00 invoice
    // discount allocates 1.2651 / 0.9273 / 4.8075 —
    // the raw shares sum 6.9999, so the +0.0001
    // remainder lands on the largest line (line 3).
    // Taxable: 28.73 → tax 4.02, total 32.75;
    // 21.06 → tax 0, total 21.06;
    // 109.19 inclusive → net 95.78, tax 13.41.
    // Net 145.57 + tax 17.43 = total 163.00.
    $response = postJson("/businesses/{$business->getKey()}/sales/pricing/preview", [
        'invoice_discount_amount' => '7',
        'lines' => [
            [
                'product_id' => $product->getKey(),
                'unit_id' => $piece->getKey(),
                'unit_quantity' => '3',
            ],
            [
                'product_id' => $exemptProduct->getKey(),
                'unit_id' => $exemptUnit->getKey(),
                'unit_quantity' => '3',
            ],
            [
                'product_id' => $inclusiveProduct->getKey(),
                'unit_id' => $inclusiveUnit->getKey(),
                'unit_quantity' => '1',
                'is_tax_inclusive' => true,
            ],
        ],
    ])->assertOk();

    $response
        ->assertJsonPath('lines.0.allocated_invoice_discount', '1.2651')
        ->assertJsonPath('lines.1.allocated_invoice_discount', '0.9273')
        ->assertJsonPath('lines.2.allocated_invoice_discount', '4.8076')
        ->assertJsonPath('invoice_discount_total', '7.0000')
        ->assertJsonPath('lines.0.net', '28.7300')
        ->assertJsonPath('lines.0.tax', '4.0200')
        ->assertJsonPath('lines.0.line_total', '32.7500')
        ->assertJsonPath('lines.1.net', '21.0600')
        ->assertJsonPath('lines.1.tax', '0.0000')
        ->assertJsonPath('lines.1.line_total', '21.0600')
        ->assertJsonPath('lines.2.net', '95.7800')
        ->assertJsonPath('lines.2.tax', '13.4100')
        ->assertJsonPath('lines.2.line_total', '109.1900')
        ->assertJsonPath('net_total', '145.5700')
        ->assertJsonPath('tax_total', '17.4300')
        ->assertJsonPath('total', '163.0000');

    // The exact-sum invariants: the lines sum
    // to the total, and net + tax == total, so
    // the F8.12 journal built from this output
    // balances.
    $json = $response->json();
    $lineSum = BigDecimal::zero();

    foreach ($json['lines'] as $line) {
        $lineSum = $lineSum->plus($line['line_total']);
    }

    expect((string) $lineSum->toScale(4))->toBe($json['total'])
        ->and((string) BigDecimal::of($json['net_total'])->plus($json['tax_total'])->toScale(4))->toBe($json['total']);
});

it('extracts VAT from inclusive prices', function () {
    [$business, $owner, $product, $piece, $carton, $retail] = pricingBusiness();

    // 10 × 114.00 = 1140.00 gross → net 1000.00, VAT 140.00.
    [$inclusiveProduct, $inclusiveUnit] = pricingProduct($business, $retail, 'standard', '114.0000');

    postJson("/businesses/{$business->getKey()}/sales/pricing/preview", [
        'is_tax_inclusive' => true,
        'lines' => [[
            'product_id' => $inclusiveProduct->getKey(),
            'unit_id' => $inclusiveUnit->getKey(),
            'unit_quantity' => '10',
        ]],
    ])
        ->assertOk()
        ->assertJsonPath('lines.0.net', '1000.0000')
        ->assertJsonPath('lines.0.tax', '140.0000')
        ->assertJsonPath('lines.0.line_total', '1140.0000')
        ->assertJsonPath('total', '1140.0000');
});

it('refuses a line with no price and a business with no active list', function () {
    [$business, $owner, $product, $piece, $carton, $retail] = pricingBusiness();

    $unpriced = createProduct(['business_id' => $business->getKey(), 'tax_class' => 'standard']);
    $unit = createUnit(['business_id' => $business->getKey(), 'name_ar' => 'قطعة جديدة', 'precision' => 0]);
    assignUnit($unpriced, $unit, 'base', '1');

    postJson("/businesses/{$business->getKey()}/sales/pricing/preview", previewPayload($unpriced, $unit))
        ->assertStatus(422)
        ->assertJsonValidationErrors('lines');

    $retail->update(['status' => PriceList::STATUS_ARCHIVED]);

    postJson("/businesses/{$business->getKey()}/sales/pricing/preview", previewPayload($product, $piece))
        ->assertStatus(422)
        ->assertJsonValidationErrors('price_list');
});

it('refuses both invoice discount forms, an excessive discount, and a foreign product or customer', function () {
    [$business, $owner, $product, $piece, $carton, $retail] = pricingBusiness();

    // Percent and amount together.
    postJson("/businesses/{$business->getKey()}/sales/pricing/preview", previewPayload($product, $piece, [
        'invoice_discount_percent' => '5',
        'invoice_discount_amount' => '5',
    ]))->assertStatus(422);

    // A discount larger than the subtotal.
    postJson("/businesses/{$business->getKey()}/sales/pricing/preview", previewPayload($product, $piece, [
        'invoice_discount_amount' => '999',
    ]))
        ->assertStatus(422)
        ->assertJsonValidationErrors('invoice_discount');

    // A product from another business.
    [$otherProduct] = conversionProduct();
    actingAs($owner);

    postJson("/businesses/{$business->getKey()}/sales/pricing/preview", previewPayload($otherProduct, $piece))
        ->assertStatus(422)
        ->assertJsonValidationErrors('lines');

    // A customer from another business.
    $foreignCustomer = Customer::factory()->create(['business_id' => $otherProduct->business_id]);

    postJson("/businesses/{$business->getKey()}/sales/pricing/preview", previewPayload($product, $piece, [
        'customer_id' => $foreignCustomer->getKey(),
    ]))
        ->assertStatus(422)
        ->assertJsonValidationErrors('customer_id');
});

it('refuses a quantity with more decimals than the unit allows and an unassigned unit', function () {
    [$business, $owner, $product, $piece, $carton, $retail] = pricingBusiness();

    // The piece has precision 0: 1.5 pieces is refused.
    postJson("/businesses/{$business->getKey()}/sales/pricing/preview", previewPayload($product, $piece, [
        'lines' => [[
            'product_id' => $product->getKey(),
            'unit_id' => $piece->getKey(),
            'unit_quantity' => '1.5',
        ]],
    ]))
        ->assertStatus(422)
        ->assertJsonValidationErrors('lines');

    // A unit never assigned to this product is refused.
    $stranger = createUnit(['business_id' => $business->getKey(), 'name_ar' => 'علبة', 'precision' => 0]);

    postJson("/businesses/{$business->getKey()}/sales/pricing/preview", previewPayload($product, $stranger))
        ->assertStatus(422)
        ->assertJsonValidationErrors('lines');
});

it('lets a cashier preview and forbids a user without the sales permission', function () {
    [$business, $owner, $product, $piece, $carton, $retail] = pricingBusiness();

    $cashier = createUser();
    addMemberWithRole($cashier, $business, RoleTemplates::TEMPLATE_CASHIER);
    actingAs($cashier);

    postJson("/businesses/{$business->getKey()}/sales/pricing/preview", previewPayload($product, $piece))
        ->assertOk();

    $warehouseUser = createUser();
    addMemberWithRole($warehouseUser, $business, RoleTemplates::TEMPLATE_WAREHOUSE);
    actingAs($warehouseUser);

    postJson("/businesses/{$business->getKey()}/sales/pricing/preview", previewPayload($product, $piece))
        ->assertForbidden();
});

it('prices a line from an explicit override and taxes it', function () {
    [$business, $owner, $product, $piece, $carton, $retail] = pricingBusiness();

    // 2 pieces × 12.00 (override, not the 10.00 list price) = 24.00
    // net, 14% VAT 3.36, total 27.36.
    postJson("/businesses/{$business->getKey()}/sales/pricing/preview", previewPayload($product, $piece, [
        'lines' => [[
            'product_id' => $product->getKey(),
            'unit_id' => $piece->getKey(),
            'unit_quantity' => '2',
            'unit_price_override' => '12.0000',
        ]],
    ]))
        ->assertOk()
        ->assertJsonPath('lines.0.unit_price', '12.0000')
        ->assertJsonPath('lines.0.unit_price_override', '12.0000')
        ->assertJsonPath('lines.0.gross', '24.0000')
        ->assertJsonPath('lines.0.net', '24.0000')
        ->assertJsonPath('lines.0.tax', '3.3600')
        ->assertJsonPath('lines.0.line_total', '27.3600')
        ->assertJsonPath('total', '27.3600');
});

it('prices a fixed line discount and derives its percent', function () {
    [$business, $owner, $product, $piece, $carton, $retail] = pricingBusiness();

    // 2 pieces × 10.00 = 20.00 gross, 5.00 off = 15.00 net
    // (a 25% derived discount), 14% VAT 2.10, total 17.10.
    postJson("/businesses/{$business->getKey()}/sales/pricing/preview", previewPayload($product, $piece, [
        'lines' => [[
            'product_id' => $product->getKey(),
            'unit_id' => $piece->getKey(),
            'unit_quantity' => '2',
            'discount_type' => 'amount',
            'discount_amount' => '5.0000',
        ]],
    ]))
        ->assertOk()
        ->assertJsonPath('lines.0.discount_type', 'amount')
        ->assertJsonPath('lines.0.line_discount', '5.0000')
        ->assertJsonPath('lines.0.discount_percent', '25.0000')
        ->assertJsonPath('lines.0.net', '15.0000')
        ->assertJsonPath('lines.0.tax', '2.1000')
        ->assertJsonPath('lines.0.line_total', '17.1000')
        ->assertJsonPath('total', '17.1000');
});

it('clamps a fixed line discount to the gross', function () {
    [$business, $owner, $product, $piece, $carton, $retail] = pricingBusiness();

    // A 50.00 discount on a 20.00 line clamps to 20.00: net 0, tax 0.
    postJson("/businesses/{$business->getKey()}/sales/pricing/preview", previewPayload($product, $piece, [
        'lines' => [[
            'product_id' => $product->getKey(),
            'unit_id' => $piece->getKey(),
            'unit_quantity' => '2',
            'discount_type' => 'amount',
            'discount_amount' => '50.0000',
        ]],
    ]))
        ->assertOk()
        ->assertJsonPath('lines.0.line_discount', '20.0000')
        ->assertJsonPath('lines.0.discount_percent', '100.0000')
        ->assertJsonPath('lines.0.net', '0.0000')
        ->assertJsonPath('lines.0.tax', '0.0000')
        ->assertJsonPath('total', '0.0000');
});

it('prices an invoice percent discount from the type/value pair', function () {
    [$business, $owner, $product, $piece, $carton, $retail] = pricingBusiness();

    // 2 pieces × 10.00 = 20.00 gross, 10% off = 2.00, net 18.00,
    // 14% VAT 2.52, total 20.52.
    postJson("/businesses/{$business->getKey()}/sales/pricing/preview", previewPayload($product, $piece, [
        'invoice_discount_type' => 'percent',
        'invoice_discount_value' => '10',
    ]))
        ->assertOk()
        ->assertJsonPath('invoice_discount_total', '2.0000')
        ->assertJsonPath('net_total', '18.0000')
        ->assertJsonPath('tax_total', '2.5200')
        ->assertJsonPath('total', '20.5200');
});

it('refuses an explicit override for a user without sales.edit_price', function () {
    [$business, $owner, $product, $piece, $carton, $retail] = pricingBusiness();

    $cashier = createUser();
    addMemberWithRole($cashier, $business, RoleTemplates::TEMPLATE_CASHIER);
    actingAs($cashier);

    postJson("/businesses/{$business->getKey()}/sales/pricing/preview", previewPayload($product, $piece, [
        'lines' => [[
            'product_id' => $product->getKey(),
            'unit_id' => $piece->getKey(),
            'unit_quantity' => '2',
            'unit_price_override' => '12.0000',
        ]],
    ]))->assertStatus(422)->assertJsonValidationErrors('lines');
});

it('names the price list and product code when a line has no price', function () {
    [$business, $owner, $product, $piece, $carton, $retail] = pricingBusiness();

    // A second product with no price row in the default list.
    $unpriced = createProduct([
        'business_id' => $business->getKey(),
        'category_id' => $product->category_id,
        'sku' => 'NOPRICE-1',
    ]);
    assignUnit($unpriced, $piece, 'base', '1');

    $response = postJson(
        "/businesses/{$business->getKey()}/sales/pricing/preview",
        previewPayload($unpriced, $piece),
    )->assertStatus(422)->assertJsonValidationErrors('lines');

    $message = $response->json('errors.lines.0');
    expect($message)->toContain('Retail')
        ->and($message)->toContain('NOPRICE-1');
});
