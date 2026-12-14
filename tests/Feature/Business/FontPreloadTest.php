<?php

declare(strict_types=1);

use App\Support\FontPreload;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

use function Pest\Laravel\get;

/**
 * The login screen is the app's front door, and its first paint was
 * waiting for the fonts to be discovered inside app.css. Two faces
 * cover what is above the fold: body (400) and heading (700).
 */
it('preloads the body and heading faces of the active language', function (): void {
    $arabic = FontPreload::forLocale('ar');
    $latin = FontPreload::forLocale('en');

    expect($arabic)->toHaveCount(2)
        ->and($latin)->toHaveCount(2);

    foreach ([...$arabic, ...$latin] as $path) {
        expect($path)->toStartWith('/build/assets/')
            ->and($path)->toEndWith('.woff2')
            ->and(is_file(public_path(ltrim($path, '/'))))->toBeTrue();
    }

    // Each language preloads its own subset only.
    expect(implode(' ', $arabic))->toContain('-arabic-')
        ->and(implode(' ', $latin))->toContain('-latin-')
        ->and(implode(' ', $arabic))->not->toContain('-latin-');
});

it('puts the preload links in the head of the page', function (): void {
    $response = get('/login')->assertOk();

    $html = (string) $response->getContent();
    $head = substr($html, 0, (int) strpos($html, '</head>'));

    foreach (FontPreload::forLocale(app()->getLocale()) as $font) {
        expect($head)->toContain('rel="preload" href="'.$font.'" as="font" type="font/woff2" crossorigin');
    }
});
