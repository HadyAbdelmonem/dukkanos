<?php

use App\Shared\Money\Money;

it('creates money from a decimal string at storage scale', function () {
    $money = Money::fromString('1250.5', 'EGP');

    expect($money->toStorageString())->toBe('1250.5000')
        ->and($money->toDisplayString())->toBe('1250.50')
        ->and($money->currency())->toBe('EGP');
});

it('normalizes the currency code to uppercase', function () {
    expect(Money::fromString('1', 'egp')->currency())->toBe('EGP');
});

it('creates zero and from-cents values', function () {
    expect(Money::zero('EGP')->toStorageString())->toBe('0.0000')
        ->and(Money::fromCents(125050, 'EGP')->toStorageString())->toBe('1250.5000')
        ->and(Money::fromCents(-99, 'EGP')->toStorageString())->toBe('-0.9900');
});

it('rejects invalid amounts', function () {
    expect(fn () => Money::fromString('1.23456', 'EGP'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => Money::fromString('1,000.00', 'EGP'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => Money::fromString('', 'EGP'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => Money::fromString('abc', 'EGP'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => Money::fromString('1.00', 'EG'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => Money::fromString('1.00', 'EGPP'))->toThrow(InvalidArgumentException::class);
});

it('rejects amounts outside the DECIMAL(18,4) range', function () {
    expect(Money::fromString('99999999999999.9999', 'EGP')->toStorageString())->toBe('99999999999999.9999')
        ->and(fn () => Money::fromString('100000000000000.0000', 'EGP'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => Money::fromString('-100000000000000.0000', 'EGP'))->toThrow(InvalidArgumentException::class);
});

it('adds and subtracts exactly, without float error', function () {
    // The classic float trap: 0.1 + 0.2 is 0.30000000000000004 in binary
    // floating point, but exactly 0.3 here.
    expect(Money::fromString('0.1', 'EGP')->add(Money::fromString('0.2', 'EGP'))->toStorageString())->toBe('0.3000')
        ->and(Money::fromString('10.00', 'EGP')->subtract(Money::fromString('3.33', 'EGP'))->toStorageString())->toBe('6.6700');
});

it('refuses to combine different currencies', function () {
    expect(fn () => Money::fromString('1', 'EGP')->add(Money::fromString('1', 'USD')))->toThrow(InvalidArgumentException::class)
        ->and(fn () => Money::fromString('1', 'EGP')->subtract(Money::fromString('1', 'USD')))->toThrow(InvalidArgumentException::class);
});

it('multiplies and divides with half-up rounding to storage scale', function () {
    expect(Money::fromString('2.50', 'EGP')->multiplyBy(3)->toStorageString())->toBe('7.5000')
        ->and(Money::fromString('10.00', 'EGP')->divideBy(3)->toStorageString())->toBe('3.3333')
        ->and(Money::fromString('10.00', 'EGP')->multiplyBy('1.5')->toStorageString())->toBe('15.0000')
        ->and(fn () => Money::fromString('10.00', 'EGP')->divideBy(0))->toThrow(InvalidArgumentException::class);
});

it('computes a percentage rounded half-up to 2 decimals (tax line rule)', function () {
    expect(Money::fromString('1000.00', 'EGP')->percentage('14')->toStorageString())->toBe('140.0000')
        ->and(Money::fromString('0.05', 'EGP')->percentage('14')->toStorageString())->toBe('0.0100')
        ->and(Money::fromString('1.00', 'EGP')->percentage('14')->toStorageString())->toBe('0.1400');
});

it('rounds half-up at the display boundary — the 2.675 float trap', function () {
    // As a binary float 2.675 is 2.67499999…, so float rounding gives 2.67.
    // As an exact decimal string it is 2.675, and half-up gives 2.68.
    expect(Money::fromString('2.675', 'EGP')->toDisplayString())->toBe('2.68')
        ->and(Money::fromString('0.005', 'EGP')->toDisplayString())->toBe('0.01')
        ->and(Money::fromString('0.004', 'EGP')->toDisplayString())->toBe('0.00')
        ->and(Money::fromString('1.005', 'EGP')->toDisplayString())->toBe('1.01');
});

it('rounds explicitly only via fromRoundedString', function () {
    expect(Money::fromRoundedString('1.23456', 'EGP')->toStorageString())->toBe('1.2346')
        ->and(Money::fromRoundedString('1.23454', 'EGP')->toStorageString())->toBe('1.2345');
});

it('compares and reports sign', function () {
    $positive = Money::fromString('5.00', 'EGP');
    $negative = Money::fromString('-5.00', 'EGP');

    expect($positive->isPositive())->toBeTrue()
        ->and($positive->isNegative())->toBeFalse()
        ->and($negative->isNegative())->toBeTrue()
        ->and(Money::zero('EGP')->isZero())->toBeTrue()
        ->and($positive->isGreaterThan(Money::fromString('4.99', 'EGP')))->toBeTrue()
        ->and($positive->isLessThan(Money::fromString('5.01', 'EGP')))->toBeTrue()
        ->and($positive->equals(Money::fromString('5.0000', 'EGP')))->toBeTrue()
        ->and($positive->equals(Money::fromString('5.00', 'USD')))->toBeFalse()
        ->and($negative->abs()->toStorageString())->toBe('5.0000');
});

it('serializes as a decimal string, never a float', function () {
    $encoded = json_encode(Money::fromString('1250.50', 'EGP'));

    expect($encoded)->toBe('"1250.5000"')
        ->and(json_decode($encoded))->toBeString();
});
