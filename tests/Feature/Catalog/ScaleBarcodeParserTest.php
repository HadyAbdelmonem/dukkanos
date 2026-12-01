<?php

declare(strict_types=1);

use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Support\ScaleBarcodeException;
use App\Modules\Catalog\Support\ScaleBarcodeParser;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/** @return array{0: Business, 1: Product} */
function scaleProduct(string $scaleCode = '00123'): array
{
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $category = createCategory(['business_id' => $business->getKey(), 'name_ar' => 'تأسيس']);
    $product = createProduct([
        'business_id' => $business->getKey(),
        'category_id' => $category->getKey(),
        'name_ar' => 'سلك نحاس 2.5 مم',
        'sku' => 'WIRE-2.5',
        'scale_item_code' => $scaleCode,
    ]);

    return [$business, $product];
}

function parseFails(string $code, string $key, Business $business): void
{
    try {
        app(ScaleBarcodeParser::class)->parse($business, $code);
        expect(false)->toBeTrue("Parsing {$code} should have thrown {$key}.");
    } catch (ScaleBarcodeException $exception) {
        expect($exception->getMessage())->toBe($key);
    }
}

it('parses a valid weight barcode', function () {
    [$business, $product] = scaleProduct();

    // 21 + 00123 + 01250 (1.250 kg) + check 3.
    $result = app(ScaleBarcodeParser::class)->parse($business, '2100123012503');

    expect($result->product->getKey())->toBe($product->getKey())
        ->and($result->valueField)->toBe('weight')
        ->and($result->quantity)->toBe('1.250')
        ->and($result->lineTotal)->toBeNull();
});

it('parses a price barcode and preserves its exact line total', function () {
    [$business, $product] = scaleProduct();
    $business->settings()->update(['scale_barcode_config' => [
        'prefixes' => ['20', '21'],
        'item_code_length' => 5,
        'item_code_position' => 2,
        'value_field' => 'price',
        'value_decimals' => 2,
        'check_digit' => true,
    ]]);
    $business->refresh();

    // 21 + 00123 + 04550 (45.50 EGP) + check 1.
    $result = app(ScaleBarcodeParser::class)->parse($business, '2100123045501');
    $parser = app(ScaleBarcodeParser::class);

    expect($result->valueField)->toBe('price')
        ->and($result->lineTotal)->toBe('45.50')
        ->and($result->quantity)->toBeNull()
        // 45.50 / 10.00 = 4.550 kg exactly.
        ->and($parser->quantityForPrice('45.50', '10.00'))->toBe('4.550')
        // 45.50 / 12.00 = 3.7916… → 3.792; the line
        // total stays 45.50 (the price-lock), it is
        // never recomputed as 3.792 × 12.00 = 45.504.
        ->and($parser->quantityForPrice('45.50', '12.00'))->toBe('3.792');
});

it('rejects an invalid prefix, an unknown product, a bad check digit and a malformed length', function () {
    [$business] = scaleProduct();
    $parser = app(ScaleBarcodeParser::class);

    // Prefix 99 is not in the default list (20–29).
    parseFails('9900123012503', 'scale.invalid_prefix', $business);
    // Item code 00999 has no product (check digit 8).
    parseFails('2100999012508', 'scale.unknown_product', $business);
    // Same weight code with a wrong check digit (3 → 4).
    parseFails('2100123012504', 'scale.bad_check_digit', $business);
    // 12 digits instead of 13.
    parseFails('210012301250', 'scale.malformed_length', $business);
    // Non-digits.
    parseFails('21ABC23012503', 'scale.malformed', $business);
});

it('parses Arabic-Indic digits identically to Western digits', function () {
    [$business, $product] = scaleProduct();

    $result = app(ScaleBarcodeParser::class)->parse($business, '٢١٠٠١٢٣٠١٢٥٠٣');

    expect($result->product->getKey())->toBe($product->getKey())
        ->and($result->quantity)->toBe('1.250');
});

it('respects the configured decimals and the check-digit flag', function () {
    [$business, $product] = scaleProduct();
    $business->settings()->update(['scale_barcode_config' => [
        'prefixes' => ['21'],
        'item_code_length' => 5,
        'item_code_position' => 2,
        'value_field' => 'weight',
        'value_decimals' => 2,
        'check_digit' => false,
    ]]);
    $business->refresh();

    // Same digits, now read with 2 decimals → 12.50 kg,
    // and the (wrong) check digit is ignored.
    $result = app(ScaleBarcodeParser::class)->parse($business, '2100123012504');

    expect($result->quantity)->toBe('12.500');
});

it('never resolves another business product', function () {
    // The product exists only in the OTHER business,
    // with the same scale code.
    $owner = actingAsOwner();
    $business = createBusinessFor($owner);
    $other = createBusinessFor(createUser());
    $category = createCategory(['business_id' => $other->getKey(), 'name_ar' => 'تأسيس']);
    createProduct([
        'business_id' => $other->getKey(),
        'category_id' => $category->getKey(),
        'name_ar' => 'سلك أجنبي',
        'sku' => 'WIRE-F',
        'scale_item_code' => '00123',
    ]);

    parseFails('2100123012503', 'scale.unknown_product', $business);
});

it('refuses a zero unit price instead of dividing by zero', function () {
    $parser = app(ScaleBarcodeParser::class);

    try {
        $parser->quantityForPrice('45.50', '0.00');
        expect(false)->toBeTrue('A zero unit price should throw.');
    } catch (ScaleBarcodeException $exception) {
        expect($exception->getMessage())->toBe('scale.invalid_unit_price');
    }
});
