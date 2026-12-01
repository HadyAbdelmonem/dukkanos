<?php

use App\Shared\Money\Money;
use App\Shared\Money\MoneyAllocator;

/**
 * @param  array<int, string>  $amounts
 * @return array<int, Money>
 */
function shares(array $amounts): array
{
    return array_map(fn (string $amount) => Money::fromString($amount, 'EGP'), $amounts);
}

/** @param array<int, Money> $shares */
function sumOf(array $shares): string
{
    return array_reduce(
        $shares,
        fn (Money $carry, Money $share) => $carry->add($share),
        Money::zero('EGP'),
    )->toDisplayString();
}

it('splits a total across equal weights with leftover cents to the first largest line', function () {
    $shares = MoneyAllocator::allocate(Money::fromString('10.00', 'EGP'), shares(['100.00', '100.00', '100.00']));

    expect(array_map(fn (Money $share) => $share->toDisplayString(), $shares))->toBe(['3.34', '3.33', '3.33'])
        ->and(sumOf($shares))->toBe('10.00');
});

it('gives the whole cent to one line when the total is a single cent', function () {
    $shares = MoneyAllocator::allocate(Money::fromString('0.01', 'EGP'), shares(['100.00', '100.00', '100.00']));

    expect(array_map(fn (Money $share) => $share->toDisplayString(), $shares))->toBe(['0.01', '0.00', '0.00'])
        ->and(sumOf($shares))->toBe('0.01');
});

it('gives everything to a single line', function () {
    $shares = MoneyAllocator::allocate(Money::fromString('7.77', 'EGP'), shares(['50.00']));

    expect(array_map(fn (Money $share) => $share->toDisplayString(), $shares))->toBe(['7.77']);
});

it('allocates zero totals as all-zero shares', function () {
    $shares = MoneyAllocator::allocate(Money::zero('EGP'), shares(['100.00', '50.00']));

    expect(array_map(fn (Money $share) => $share->toDisplayString(), $shares))->toBe(['0.00', '0.00']);
});

it('splits an odd-cent total across unequal weights, leftover to the largest line', function () {
    // Exact shares: 5.714…, 2.857…, 1.428… → floored 5.71, 2.85, 1.42 (9.98);
    // the 0.02 remainder goes to the largest line (100.00).
    $shares = MoneyAllocator::allocate(Money::fromString('10.00', 'EGP'), shares(['100.00', '50.00', '25.00']));

    expect(array_map(fn (Money $share) => $share->toDisplayString(), $shares))->toBe(['5.73', '2.85', '1.42'])
        ->and(sumOf($shares))->toBe('10.00');
});

it('splits an exact odd-cent total with no remainder', function () {
    $shares = MoneyAllocator::allocate(Money::fromString('0.03', 'EGP'), shares(['1.00', '1.00', '1.00']));

    expect(array_map(fn (Money $share) => $share->toDisplayString(), $shares))->toBe(['0.01', '0.01', '0.01']);
});

it('rejects negative totals, negative weights, currency mismatch and all-zero weights', function () {
    expect(fn () => MoneyAllocator::allocate(Money::fromString('-1.00', 'EGP'), shares(['100.00'])))->toThrow(InvalidArgumentException::class)
        ->and(fn () => MoneyAllocator::allocate(Money::fromString('1.00', 'EGP'), [Money::fromString('-100.00', 'EGP')]))->toThrow(InvalidArgumentException::class)
        ->and(fn () => MoneyAllocator::allocate(Money::fromString('1.00', 'EGP'), [Money::fromString('100.00', 'USD')]))->toThrow(InvalidArgumentException::class)
        ->and(fn () => MoneyAllocator::allocate(Money::fromString('1.00', 'EGP'), shares(['0.00', '0.00'])))->toThrow(InvalidArgumentException::class);
});

it('returns an empty allocation for empty weights', function () {
    expect(MoneyAllocator::allocate(Money::zero('EGP'), []))->toBe([]);
});
