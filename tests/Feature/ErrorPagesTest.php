<?php

use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;

use function Pest\Laravel\get;

// F1.4 / E1.5 — Inertia error pages (403/404/419/500). The translated
// strings are rendered client-side by laravel-vue-i18n, so the server
// response is asserted on the Inertia component + status, not the text.

it('renders the Inertia 404 page for an unknown URL', function () {
    get('/no-such-page')
        ->assertNotFound()
        ->assertSee('Errors\/404', false);
});

it('renders the Inertia 403 page', function () {
    Route::get('/forbidden-test', fn () => abort(403));

    get('/forbidden-test')
        ->assertForbidden()
        ->assertSee('Errors\/403', false);
});

it('renders the Inertia 419 page for a CSRF token mismatch', function () {
    // Laravel disables CSRF verification while running tests, so a real
    // token-less POST cannot produce a 419 here. The rendering itself is
    // what this feature owns: throwing the same exception the CSRF
    // middleware throws must render the Inertia 419 page.
    Route::get('/csrf-test', function () {
        throw new TokenMismatchException;
    });

    get('/csrf-test')->assertStatus(419)->assertSee('Errors\/419', false);
});

it('renders the Inertia 500 page when a route throws', function () {
    Route::get('/boom-test', function () {
        throw new RuntimeException('boom');
    })->withoutMiddleware(VerifyCsrfToken::class);

    get('/boom-test')
        ->assertStatus(500)
        ->assertSee('Errors\/500', false);
});

it('keeps JSON responses for JSON requests', function () {
    get('/no-such-page', ['Accept' => 'application/json'])
        ->assertNotFound()
        ->assertJsonPath('message', 'The route no-such-page could not be found.');
});
