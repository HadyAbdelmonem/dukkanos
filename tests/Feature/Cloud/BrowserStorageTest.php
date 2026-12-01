<?php

// F1.7 / E1.9 — the browser must never hold authoritative data.
// No localStorage / sessionStorage / IndexedDB / service-worker usage
// anywhere in the frontend source or Blade views, no service-worker
// file in public/, and the session cookie carries an ID only (the
// session itself lives server-side), HttpOnly + SameSite=lax, with
// `secure` driven by SESSION_SECURE_COOKIE in production.
//
// This is a static check: it proves the code never asks the browser to
// store anything authoritative. It is re-verified with a real browser
// inspection at the first real screens (Phase 2).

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

    $files = array_merge(
        glob(base_path('resources/js/**/*.{ts,vue}'), GLOB_BRACE) ?: [],
        glob(base_path('resources/views/**/*.blade.php'), GLOB_BRACE) ?: [],
    );

    expect($files)->not->toBeEmpty();

    $offenders = [];

    foreach ($files as $file) {
        $contents = file_get_contents($file);

        foreach ($patterns as $pattern) {
            if (str_contains($contents, $pattern)) {
                $offenders[] = basename($file).": {$pattern}";
            }
        }
    }

    expect($offenders)->toBe([]);
});

it('ships no service-worker file', function () {
    expect(file_exists(public_path('sw.js')))->toBeFalse()
        ->and(file_exists(public_path('service-worker.js')))->toBeFalse();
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
