<?php

use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

use function Pest\Laravel\get;
use function Pest\Laravel\post;

// F1.7 / E1.8 (foundation) — retry safety of the endpoints that exist.
// The locale switch is the only mutating endpoint so far: submitting the
// same request twice (e.g. a user double-clicking, or a client retrying
// after a dropped connection) must produce the same result, not a
// duplicated or corrupted state. The full E1.8 test — an interrupted
// business POST with an idempotency key — needs the first business
// endpoint (Phase 2/3) and is recorded Not Run in the F1.7 plan.

it('is safe to retry the locale switch: same result, one stored value', function () {
    get('/login');

    post('/locale/en', ['_token' => session()->token()])->assertRedirect('/login');
    // The retry: the exact same request again.
    post('/locale/en', ['_token' => session()->token()])->assertRedirect('/login');

    get('/login')
        ->assertOk()
        ->assertSee('lang="en"', false)
        ->assertSee('dir="ltr"', false);

    expect(session()->get('locale'))->toBe('en');
});

it('is safe to repeat the health check', function () {
    get('/health')->assertOk()->assertJsonPath('status', 'ok');
    get('/health')->assertOk()->assertJsonPath('status', 'ok');
});
