<?php

use App\Shared\Arabic\ArabicNormalizer;

it('unifies alef forms', function () {
    expect(ArabicNormalizer::normalize('أفياش'))->toBe('افياش')
        ->and(ArabicNormalizer::normalize('إفياش'))->toBe('افياش')
        ->and(ArabicNormalizer::normalize('آفياش'))->toBe('افياش')
        ->and(ArabicNormalizer::normalize('ٱفياش'))->toBe('افياش');
});

it('unifies teh marbuta with heh', function () {
    expect(ArabicNormalizer::normalize('لمبة'))->toBe('لمبه')
        ->and(ArabicNormalizer::normalize('ماسوره'))->toBe('ماسوره');
});

it('unifies yeh forms and waw-with-hamza', function () {
    expect(ArabicNormalizer::normalize('مرنة ى'))->toBe('مرنه ي')
        ->and(ArabicNormalizer::normalize('قارئ'))->toBe('قاري')
        ->and(ArabicNormalizer::normalize('مؤمن'))->toBe('مومن');
});

it('keeps standalone hamza', function () {
    expect(ArabicNormalizer::normalize('قراءة'))->toBe('قراءه');
});

it('strips tashkeel and tatweel', function () {
    expect(ArabicNormalizer::normalize('مَفتَاح إضاءة'))->toBe('مفتاح اضاءه')
        ->and(ArabicNormalizer::normalize('كـــابـــل'))->toBe('كابل')
        ->and(ArabicNormalizer::normalize('السَّلَام'))->toBe('السلام');
});

it('converts Arabic-Indic and Extended Arabic-Indic digits to Western', function () {
    expect(ArabicNormalizer::normalize('قاطع ٣٢ أمبير'))->toBe('قاطع 32 امبير')
        ->and(ArabicNormalizer::normalize('قاطع ۳۲ أمبير'))->toBe('قاطع 32 امبير')
        ->and(ArabicNormalizer::normalize('٢.٥'))->toBe('2.5')
        ->and(ArabicNormalizer::normalize('٢٫٥'))->toBe('2.5');
});

it('lowercases Latin and handles mixed Arabic/Latin', function () {
    expect(ArabicNormalizer::normalize('سويتش Schneider'))->toBe('سويتش schneider')
        ->and(ArabicNormalizer::normalize('LED لمبة'))->toBe('led لمبه');
});

it('collapses repeated spaces, trims, and returns empty for empty input', function () {
    expect(ArabicNormalizer::normalize('  كابل   نحاس  '))->toBe('كابل نحاس')
        ->and(ArabicNormalizer::normalize(''))->toBe('')
        ->and(ArabicNormalizer::normalize('   '))->toBe('')
        ->and(ArabicNormalizer::tokens(''))->toBe([]);
});

it('splits the multiplication sign so dimensions tokenize', function () {
    expect(ArabicNormalizer::normalize('كابل نحاس 3×2.5'))->toBe('كابل نحاس 3 2.5')
        ->and(ArabicNormalizer::tokens('كابل نحاس 3×2.5'))->toBe(['كابل', 'نحاس', '3', '2.5']);
});

it('does not alter the original name', function () {
    $name = 'مَفتَاح إضاءة';

    $normalized = ArabicNormalizer::normalize($name);

    expect($name)->toBe('مَفتَاح إضاءة')
        ->and($normalized)->toBe('مفتاح اضاءه')
        ->and($normalized)->not->toBe($name);
});

it('matches every Appendix B case at the token level', function (string $stored, string $query) {
    $storedTokens = ArabicNormalizer::tokens($stored);
    $queryTokens = ArabicNormalizer::tokens($query);

    foreach ($queryTokens as $token) {
        expect($storedTokens)->toContain($token);
    }
})->with([
    'cable by name' => ['كابل نحاس 3×2.5', 'كابل'],
    'cable by name and size' => ['كابل نحاس 3×2.5', 'كابل 2.5'],
    'cable by size first (order-independent)' => ['كابل نحاس 3×2.5', '2.5 كابل'],
    'teh marbuta' => ['لمبة LED موفرة', 'لمبه'],
    'alef forms' => ['أفياش', 'افياش'],
    'alef forms 2' => ['إفياش', 'افياش'],
    'tashkeel' => ['مَفتَاح إضاءة', 'مفتاح'],
    'alef maksura and teh marbuta' => ['ماسورة مرنة ى', 'ماسوره مرنه'],
    'digits and hamza' => ['قاطع ٣٢ أمبير', '32 امبير'],
    'mixed Arabic/Latin' => ['سويتش Schneider', 'schneider سويتش'],
]);

it('keeps barcode digits unchanged for exact lookup', function () {
    expect(ArabicNormalizer::normalize('6221234567890'))->toBe('6221234567890');
});
