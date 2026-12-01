<?php

declare(strict_types=1);

use App\Modules\Catalog\Support\TaxCalculator;

it('charges a standard exclusive line at the rate, half-up to 2 decimals', function () {
    $calculator = new TaxCalculator;

    expect($calculator->calculate('100.00', '14.00', false, 'standard'))->toBe([
        'net' => '100.00',
        'tax' => '14.00',
        'gross' => '114.00',
    ])
        // Odd cents: 100.01 × 14% = 14.0014 → 14.00.
        ->and($calculator->calculate('100.01', '14.00', false, 'standard'))->toBe([
            'net' => '100.01',
            'tax' => '14.00',
            'gross' => '114.01',
        ])
        // 33.33 × 14% = 4.6662 → 4.67.
        ->and($calculator->calculate('33.33', '14.00', false, 'standard'))->toBe([
            'net' => '33.33',
            'tax' => '4.67',
            'gross' => '38.00',
        ]);
});

it('extracts the net from an inclusive line so net + tax == gross exactly', function () {
    $calculator = new TaxCalculator;

    // 114.00 gross at 14% → net 100.00, tax 14.00.
    expect($calculator->calculate('114.00', '14.00', true, 'standard'))->toBe([
        'net' => '100.00',
        'tax' => '14.00',
        'gross' => '114.00',
    ])
        // Odd cents: 100.01 gross → net 87.73, tax 12.28
        // (87.73 + 12.28 == 100.01 exactly).
        ->and($calculator->calculate('100.01', '14.00', true, 'standard'))->toBe([
            'net' => '87.73',
            'tax' => '12.28',
            'gross' => '100.01',
        ]);
});

it('charges nothing for exempt and zero-rated lines, keeping the class', function () {
    $calculator = new TaxCalculator;

    expect($calculator->calculate('100.00', '14.00', false, 'exempt'))->toBe([
        'net' => '100.00',
        'tax' => '0.00',
        'gross' => '100.00',
    ])->and($calculator->calculate('100.00', '14.00', true, 'zero_rated'))->toBe([
        'net' => '100.00',
        'tax' => '0.00',
        'gross' => '100.00',
    ]);
});

it('keeps a mixed-class invoice total exact (sum of lines == total)', function () {
    $calculator = new TaxCalculator;

    $lines = [
        $calculator->calculate('100.00', '14.00', false, 'standard'),
        $calculator->calculate('50.00', '14.00', false, 'exempt'),
        $calculator->calculate('33.33', '14.00', false, 'standard'),
        $calculator->calculate('25.50', '14.00', false, 'zero_rated'),
    ];

    $net = '0.00';
    $tax = '0.00';
    $gross = '0.00';
    foreach ($lines as $line) {
        $net = bcadd($net, $line['net'], 2);
        $tax = bcadd($tax, $line['tax'], 2);
        $gross = bcadd($gross, $line['gross'], 2);
    }

    expect($net)->toBe('208.83')
        ->and($tax)->toBe('18.67')
        ->and($gross)->toBe('227.50')
        ->and(bcadd($net, $tax, 2))->toBe($gross);
});
