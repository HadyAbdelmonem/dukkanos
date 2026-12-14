<?php

declare(strict_types=1);

/**
 * Build assets are content-hashed: a file name never means two
 * different bytes, so both the browser and a shared cache may keep
 * them for a year. The browser side was already `immutable`; the
 * edge (Cloudflare) kept expiring them and re-fetching from the
 * origin, which cost ~600 ms per asset on the visit that found the
 * copy stale — `s-maxage` is the missing half.
 *
 * The service worker and the web manifest sit at the web root and
 * must NOT inherit that rule, or a shipped update never reaches the
 * phone.
 */
it('lets the browser and the edge cache hashed build assets for a year', function (): void {
    $htaccess = (string) file_get_contents(public_path('.htaccess'));

    expect($htaccess)->toContain('SetEnvIf Request_URI "^/build/" BUILD_ASSET')
        ->and($htaccess)->toContain(
            'Header set Cache-Control "public, max-age=31536000, immutable, s-maxage=31536000" env=BUILD_ASSET',
        );
});

it('keeps the service worker and manifest out of the long-cache rule', function (): void {
    $htaccess = (string) file_get_contents(public_path('.htaccess'));

    // The rule is scoped by request path, not by extension, so
    // /sw.js and /manifest.webmanifest never match it.
    expect($htaccess)->not->toContain('<FilesMatch')
        ->and($htaccess)->toContain('env=BUILD_ASSET');
});
