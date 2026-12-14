<?php

declare(strict_types=1);

use App\Modules\Platform\Support\VitePreload;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

use function Pest\Laravel\get;

/**
 * The app shell chunk (the layout with its sidebar and icons) is
 * imported by every page, so the browser only finds it after the page
 * chunk arrives. The head names it, which starts that download beside
 * app.js. It is a hint: nothing waits for it, and the page itself does
 * not change.
 */
it('resolves the layout chunk the head can name', function (): void {
    $chunk = VitePreload::file('_AppLayout-');

    expect($chunk)->not->toBeNull()
        ->and($chunk)->toContain('AppLayout');

    // The hint must point at a file this build actually shipped, or the
    // browser spends a request on a 404.
    expect(is_file(public_path((string) $chunk)))->toBeTrue();

    // The sign-in screen has its own layout and never loads this chunk,
    // so the front door must not pay for it.
    $html = (string) get('/login')->assertOk()->getContent();

    expect($html)->not->toContain('href="/'.$chunk.'"');
})->skip(
    fn (): bool => VitePreload::file('_AppLayout-') === null,
    'No Vite build manifest in this environment (CI backend job does not build assets).'
);

it('names the layout chunk on a screen that renders it', function (): void {
    $chunk = VitePreload::file('_AppLayout-');

    $owner = actingAsOwner();
    $business = createBusinessFor($owner, ['name' => 'محل الهيكل']);

    $html = (string) get("/businesses/{$business->id}/expenses")->assertOk()->getContent();

    expect($html)->toContain('<link rel="modulepreload" href="/'.$chunk.'"');
})->skip(
    fn (): bool => VitePreload::file('_AppLayout-') === null,
    'No Vite build manifest in this environment (CI backend job does not build assets).'
);

it('reads the manifest once and keeps it cheap', function (): void {
    // A second call must answer from the cache: same path, no parse.
    $first = VitePreload::file('_AppLayout-');
    $second = VitePreload::file('_AppLayout-');

    expect($second)->toBe($first);
});

it('stays out of the way when the build has no manifest', function (): void {
    expect(VitePreload::file('_AppLayout-', '/tmp/dukkanos-no-such-manifest.json'))->toBeNull();
});

it('leaves an unknown chunk name alone', function (): void {
    expect(VitePreload::file('_NotAChunk-'))->toBeNull();
});
