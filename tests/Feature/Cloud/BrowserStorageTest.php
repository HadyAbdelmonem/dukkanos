<?php

use Illuminate\Support\Facades\File;

// F1.7 / E1.9 — the browser must never hold authoritative data.
// No localStorage / sessionStorage / IndexedDB usage anywhere in the
// frontend source or Blade views, and the session cookie carries an ID
// only (the session itself lives server-side), HttpOnly + SameSite=lax,
// with `secure` driven by SESSION_SECURE_COOKIE in production.
//
// F12.5 REFINEMENT (E12.4 — the owner PWA): the Roadmap's Phase 12 line
// requires an installable PWA, and installability requires a service
// worker. The E1.9 rule therefore no longer bans the worker itself —
// it bans the worker from holding AUTHORITATIVE data. The one worker
// (`public/sw.js`) caches first ONLY the immutable Vite build assets
// and the two PWA icons; every navigation and every other request goes
// to the network, so no application data, HTML, or API response is ever
// served from the browser. The single registration lives in
// `resources/views/app.blade.php` and is the only `serviceWorker`
// reference the frontend is allowed to carry. This is a static check:
// it proves the code never asks the browser to store anything
// authoritative. It is re-verified with a real browser inspection at
// the first real screens (Phase 2).

it('uses no browser storage APIs in the frontend source', function () {
    $patterns = [
        'localStorage',
        'sessionStorage',
        'indexedDB',
        'IDBDatabase',
        'serviceWorker',
        'navigator.serviceWorker',
        'caches.open',
        'CacheStorage',
    ];

    // Recursive scan (fix v2 item 6): PHP's glob ** behaves like a
    // single *, so the old pattern matched only ~13% of the
    // frontend, and GLOB_BRACE is undefined on some PHP builds.
    // File::allFiles() recurses the whole tree, including the
    // app shell directly under views/ (the one permitted
    // service-worker registration).
    $jsFiles = collect(File::allFiles(resource_path('js')))
        ->filter(fn ($file): bool => in_array($file->getExtension(), ['ts', 'vue'], true))
        ->map(fn ($file): string => $file->getPathname())
        ->values()
        ->all();
    $bladeFiles = collect(File::allFiles(resource_path('views')))
        ->filter(fn ($file): bool => str_ends_with($file->getFilename(), '.blade.php'))
        ->map(fn ($file): string => $file->getPathname())
        ->values()
        ->all();
    $files = array_merge($jsFiles, $bladeFiles);

    // Report the real coverage so a shrinking scan is visible,
    // and pin floors well above the old glob's 38 + 4 (+ shell).
    fwrite(STDERR, sprintf(
        "\nBrowserStorageTest scanned %d JS/TS/Vue files and %d Blade files.\n",
        count($jsFiles),
        count($bladeFiles),
    ));
    expect(count($jsFiles))->toBeGreaterThan(200)
        ->and(count($bladeFiles))->toBeGreaterThanOrEqual(15)
        ->and($files)->toContain(resource_path('views/app.blade.php'));

    $offenders = [];
    $registrations = 0;

    foreach ($files as $file) {
        $contents = (string) file_get_contents($file);

        if (basename($file) === 'app.blade.php') {
            // The single permitted service-worker registration (F12.5):
            // the feature-detect plus the register call, nothing more.
            // Strip exactly those two strings before the pattern scan,
            // and count the registration.
            $registrations = substr_count($contents, "navigator.serviceWorker.register('/sw.js')");
            $contents = str_replace(
                ["'serviceWorker' in navigator", "navigator.serviceWorker.register('/sw.js')"],
                '',
                $contents,
            );
        }

        foreach ($patterns as $pattern) {
            if (str_contains($contents, $pattern)) {
                $offenders[] = str_replace(base_path().'/', '', $file).": {$pattern}";
            }
        }
    }

    expect($offenders)->toBe([])
        ->and($registrations)->toBe(1);
});

it('ships a service worker that caches no authoritative data', function () {
    expect(file_exists(public_path('sw.js')))->toBeTrue()
        ->and(file_exists(public_path('service-worker.js')))->toBeFalse();

    $worker = (string) file_get_contents(public_path('sw.js'));

    // It caches first only the immutable build assets and the icons.
    expect($worker)->toContain('/build/assets/')
        ->and($worker)->toContain('icon-(192|512)')
        // And it holds no browser storage API of any kind.
        ->and($worker)->not->toContain('localStorage')
        ->and($worker)->not->toContain('sessionStorage')
        ->and($worker)->not->toContain('indexedDB');
});

it('keeps the session server-side with a safe cookie', function () {
    // The session driver is server-side (database by default, array in
    // tests) — the cookie carries an ID only, never session data.
    expect(config('session.driver'))->toBeIn(['database', 'redis', 'array', 'file', 'memcached'])
        ->and(config('session.http_only'))->toBeTrue()
        ->and(config('session.same_site'))->toBe('lax')
        // `secure` is env-driven (SESSION_SECURE_COOKIE=true in prod);
        // in the test environment it is unset (null) by design.
        ->and(config('session.secure'))->toBeIn([false, null]);
});
