<?php

use App\Modules\Catalog\Support\AttributeValueValidator;

it('accepts non-empty text values', function () {
    expect(AttributeValueValidator::isValid('text', 'أحمر'))->toBeTrue()
        ->and(AttributeValueValidator::isValid('text', ''))->toBeFalse();
});

it('accepts numeric values for number attributes', function () {
    expect(AttributeValueValidator::isValid('number', '16'))->toBeTrue()
        ->and(AttributeValueValidator::isValid('number', '2.5'))->toBeTrue()
        ->and(AttributeValueValidator::isValid('number', 'abc'))->toBeFalse();
});

it('accepts English and Arabic boolean words and normalises them', function () {
    expect(AttributeValueValidator::isValid('boolean', 'true'))->toBeTrue()
        ->and(AttributeValueValidator::isValid('boolean', 'نعم'))->toBeTrue()
        ->and(AttributeValueValidator::isValid('boolean', 'لا'))->toBeTrue()
        ->and(AttributeValueValidator::isValid('boolean', 'maybe'))->toBeFalse()
        ->and(AttributeValueValidator::normaliseBoolean('نعم'))->toBe('true')
        ->and(AttributeValueValidator::normaliseBoolean('لا'))->toBe('false')
        ->and(AttributeValueValidator::normaliseBoolean('YES'))->toBe('true')
        ->and(AttributeValueValidator::normaliseBoolean('0'))->toBe('false')
        ->and(AttributeValueValidator::normaliseBoolean('maybe'))->toBeNull();
});

it('requires select values to be inside the options', function () {
    $options = ['S', 'M', 'L'];

    expect(AttributeValueValidator::isValid('select', 'M', $options))->toBeTrue()
        ->and(AttributeValueValidator::isValid('select', 'XL', $options))->toBeFalse()
        ->and(AttributeValueValidator::isValid('select', 'M', null))->toBeFalse()
        ->and(AttributeValueValidator::isValid('select', 'M', []))->toBeFalse();
});

it('accepts valid dates only', function () {
    expect(AttributeValueValidator::isValid('date', '2026-12-01'))->toBeTrue()
        ->and(AttributeValueValidator::isValid('date', '2026-02-30'))->toBeFalse()
        ->and(AttributeValueValidator::isValid('date', '01/12/2026'))->toBeFalse()
        ->and(AttributeValueValidator::isValid('date', 'tomorrow'))->toBeFalse();
});

it('rejects unknown types', function () {
    expect(AttributeValueValidator::isValid('color', 'red'))->toBeFalse();
});
