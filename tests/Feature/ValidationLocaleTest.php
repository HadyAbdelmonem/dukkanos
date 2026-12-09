<?php

use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ViewErrorBag;

use function Pest\Laravel\get;
use function Pest\Laravel\post;

// F1.4 / E1.5 — validation messages follow the active locale.

beforeEach(function () {
    // A test-only route in the web group (so it gets the session and the
    // SetLocale middleware like a real route), CSRF-exempt so the test
    // exercises validation, not the token. The app's real routes keep CSRF
    // protection. NOTE: a route registered in a test without the web group
    // has no session at all — the first version of this test silently
    // validated in the default locale for that reason.
    Route::middleware('web')->post('/validate-test', function (Request $request) {
        $request->validate(['name' => 'required|string|min:3']);

        return response()->json(['ok' => true]);
    })->withoutMiddleware(VerifyCsrfToken::class);
});

it('reports validation errors in Arabic by default', function () {
    // NOTE: session('errors') is read directly (not assertSessionHasErrors):
    // after the request the session has been saved, which converts the
    // ViewErrorBag to its array form (prepareErrorBagForSerialization), and
    // assertSessionHasErrors() re-starts the session, which purges the
    // flashed bag. The array form is the framework's own serialized shape.
    post('/validate-test', ['name' => 'ab'])->assertRedirect();

    $errors = session('errors');
    $messages = $errors instanceof ViewErrorBag
        ? $errors->get('name')
        : ($errors['default']['messages']['name'] ?? []);
    expect($messages[0])->toContain('أحرف');
});

it('reports validation errors in English after switching locale', function () {
    get('/login');
    post('/locale/en', ['_token' => session()->token()])->assertRedirect('/login');

    post('/validate-test', ['name' => 'ab'])->assertRedirect();

    $errors = session('errors');
    $messages = $errors instanceof ViewErrorBag
        ? $errors->get('name')
        : ($errors['default']['messages']['name'] ?? []);
    expect($messages[0])->toContain('characters');
});
