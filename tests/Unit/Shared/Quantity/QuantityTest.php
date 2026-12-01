<?php

use App\Shared\Quantity\Quantity;

it('creates quantities from strings and integers at storage scale', function () {
    expect(Quantity::fromString('2.5')->toStorageString())->toBe('2.500')
        ->and(Quantity::fromInt(3)->toStorageString())->toBe('3.000')
        ->and(Quantity::zero()->toStorageString())->toBe('0.000');
});

it('rejects invalid quantities', function () {
    expect(fn () => Quantity::fromString('1.2345'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => Quantity::fromString('1,000'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => Quantity::fromString(''))->toThrow(InvalidArgumentException::class)
        ->and(fn () => Quantity::fromString('abc'))->toThrow(InvalidArgumentException::class);
});

it('rejects quantities outside the DECIMAL(18,3) range', function () {
    expect(Quantity::fromString('999999999999999.999')->toStorageString())->toBe('999999999999999.999')
        ->and(fn () => Quantity::fromString('1000000000000000.000'))->toThrow(InvalidArgumentException::class);
});

it('adds and subtracts exactly, without float error', function () {
    expect(Quantity::fromString('0.1')->add(Quantity::fromString('0.2'))->toStorageString())->toBe('0.300')
        ->and(Quantity::fromString('10.000')->subtract(Quantity::fromString('3.333'))->toStorageString())->toBe('6.667');
});

it('allows negative quantities (returns and adjustments decide at the domain level)', function () {
    $negative = Quantity::fromString('-2.5');

    expect($negative->isNegative())->toBeTrue()
        ->and($negative->abs()->toStorageString())->toBe('2.500');
});

it('multiplies and divides with half-up rounding to storage scale', function () {
    expect(Quantity::fromString('2.500')->multiplyBy(3)->toStorageString())->toBe('7.500')
        ->and(Quantity::fromString('1.000')->divideBy(3)->toStorageString())->toBe('0.333')
        ->and(Quantity::fromString('10.000')->multiplyBy('0.5')->toStorageString())->toBe('5.000')
        ->and(fn () => Quantity::fromString('1.000')->divideBy(0))->toThrow(InvalidArgumentException::class);
});

it('compares and reports sign', function () {
    expect(Quantity::fromString('5.000')->isPositive())->toBeTrue()
        ->and(Quantity::zero()->isZero())->toBeTrue()
        ->and(Quantity::fromString('5.000')->isGreaterThan(Quantity::fromString('4.999')))->toBeTrue()
        ->and(Quantity::fromString('5.000')->isLessThan(Quantity::fromString('5.001')))->toBeTrue()
        ->and(Quantity::fromString('5.000')->equals(Quantity::fromString('5.0')))->toBeTrue();
});

it('serializes as a decimal string, never a float', function () {
    $encoded = json_encode(Quantity::fromString('2.5'));

    expect($encoded)->toBe('"2.500"')
        ->and(json_decode($encoded))->toBeString();
});
