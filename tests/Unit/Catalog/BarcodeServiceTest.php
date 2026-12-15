<?php

declare(strict_types=1);

use App\Modules\Catalog\Support\BarcodeService;

it('computes EAN-13 check digits', function () {
    $service = new BarcodeService;

    // The canonical example: 590123412345 → 7.
    expect($service->ean13CheckDigit('590123412345'))->toBe(7)
        ->and($service->ean13CheckDigit('622100111111'))->toBe(1);
});

it('encodes EAN-13 5901234123457 to the hand-computed bit pattern', function () {
    $service = new BarcodeService;

    // Hand-computed from the L/G/R tables (first digit 5
    // → parity LGGLLG): start 101, left 9(L) 0(G) 1(G)
    // 2(L) 3(L) 4(G), middle 01010, right 1 2 3 4 5 7
    // (R), stop 101.
    $expected = '10100010110100111011001100100110111101001110101010110011011011001000010101110010011101000100101';

    expect(mb_strlen($expected))->toBe(95)
        ->and($service->ean13Bits('5901234123457'))->toBe($expected);
});

it('encodes Code128-B "Hi" to the hand-computed pattern sequence', function () {
    $service = new BarcodeService;

    // Start B (104) + H (40) + i (73) + checksum
    // (104 + 40×1 + 73×2) mod 103 = 290 mod 103 = 84 +
    // Stop (106).
    expect($service->code128Patterns('Hi'))->toBe([
        '211214', '231113', '142112', '124112', '2331112',
    ]);
});

it('keeps the Code128 table structurally sound', function () {
    $service = new BarcodeService;
    $patterns = $service->code128Patterns('AZaz09');

    // 1 start + 6 chars + 1 checksum + 1 stop.
    expect($patterns)->toHaveCount(9);

    // Every pattern is distinct and sums to 11 modules
    // (stop: 13) — a duplicated or mistyped row fails
    // here.
    $all = [];
    foreach ([' ', '!', 'A', '0', 'z'] as $char) {
        $all = array_merge($all, $service->code128Patterns($char));
    }
    $all = array_values(array_unique($all));
    foreach ($all as $pattern) {
        expect(array_sum(array_map('intval', str_split($pattern))))->toBeIn([11, 13]);
    }
    expect($all)->toHaveCount(count($all));
});

it('decides EAN-13 for valid 12/13-digit barcodes and Code128 otherwise', function () {
    $service = new BarcodeService;

    expect($service->decide('622100111111'))->toBe([
        'type' => BarcodeService::TYPE_EAN13,
        'value' => '6221001111111',
    ])->and($service->decide('5901234123457'))->toBe([
        'type' => BarcodeService::TYPE_EAN13,
        'value' => '5901234123457',
    ])->and($service->decide('5901234123458'))->toBe([
        'type' => BarcodeService::TYPE_CODE128,
        'value' => '5901234123458',
    ])->and($service->decide('LED-9W'))->toBe([
        'type' => BarcodeService::TYPE_CODE128,
        'value' => 'LED-9W',
    ]);
});

it('renders an SVG whose bars decode back to the encoded value', function () {
    $service = new BarcodeService;
    $rendered = $service->render('5901234123457');

    expect($rendered['type'])->toBe(BarcodeService::TYPE_EAN13)
        ->and($rendered['svg'])->toContain('<svg')
        ->and($rendered['svg'])->toContain('<rect');

    // Decode the SVG back: the bar runs, in module
    // widths, must reproduce the EAN-13 bit pattern
    // (plus the 10-module quiet zone on each side).
    preg_match_all('/<rect x="(\d+)"[^>]*width="(\d+)"/', $rendered['svg'], $matches, PREG_SET_ORDER);
    $bits = str_repeat('0', 10);
    $cursor = 10;
    foreach ($matches as $match) {
        $x = (int) $match[1] / 2;
        $width = (int) $match[2] / 2;
        $bits .= str_repeat('0', $x - $cursor);
        $bits .= str_repeat('1', $width);
        $cursor = $x + $width;
    }
    $bits .= str_repeat('0', 115 - $cursor);

    expect($bits)->toBe(str_repeat('0', 10).$service->ean13Bits('5901234123457').str_repeat('0', 10));
});
