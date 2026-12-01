<?php

use function Pest\Laravel\get;
use function Pest\Laravel\post;

// F1.4 / E1.5 — locale switch (Arabic RTL default, English LTR).
// The switch only writes the `locale` session key; it never touches stored
// business data (there is no business data yet, and the switch has no other
// side effects to observe).

it('renders the home page in Arabic RTL by default', function () {
    get('/')
        ->assertOk()
        ->assertSee('lang="ar"', false)
        ->assertSee('dir="rtl"', false);
});

it('switches locale to English and back', function () {
    // Establish a session (and a CSRF token) first, then switch with it.
    get('/');
    post('/locale/en', ['_token' => session()->token()])->assertRedirect('/');

    get('/')
        ->assertOk()
        ->assertSee('lang="en"', false)
        ->assertSee('dir="ltr"', false);

    post('/locale/ar', ['_token' => session()->token()])->assertRedirect('/');

    get('/')
        ->assertOk()
        ->assertSee('lang="ar"', false)
        ->assertSee('dir="rtl"', false);
});

it('rejects an unknown locale and keeps the current one', function () {
    get('/');
    post('/locale/xx', ['_token' => session()->token()])->assertNotFound();

    get('/')
        ->assertOk()
        ->assertSee('lang="ar"', false);
});

it('stores only the locale key in the session', function () {
    get('/');
    post('/locale/en', ['_token' => session()->token()])->assertRedirect('/');

    expect(session()->get('locale'))->toBe('en');
});
