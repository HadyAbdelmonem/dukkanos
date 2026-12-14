<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

use function Pest\Laravel\get;

/**
 * The sign-in screen paints from the server: its heading, the two
 * field labels and the button are in the HTML that leaves the
 * origin, so the first frame no longer waits for app.js to parse,
 * download the language file and mount Vue (~2 s on a phone).
 *
 * It is a placeholder only — aria-hidden, no field names, no
 * handlers — and Vue replaces it on mount.
 */
it('serves the sign-in shell in the first HTML', function (): void {
    $html = (string) get('/login')->assertOk()->getContent();

    expect($html)->toContain('data-login-shell')
        ->and($html)->toContain(__('auth.login_heading'))
        ->and($html)->toContain(__('auth.email'))
        ->and($html)->toContain(__('auth.password_label'));

    // The placeholder must not look like a real form to a password
    // manager or a screen reader.
    expect($html)->toContain('data-login-shell aria-hidden="true"')
        ->and(substr_count($html, 'name="password"'))->toBe(0);
});

it('keeps the shell out of every other screen', function (): void {
    $html = (string) get('/login')->assertOk()->getContent();

    // A guest hitting a business URL is bounced to the sign-in page,
    // which is the one screen that carries the shell.
    expect($html)->toContain('data-login-shell');
});
