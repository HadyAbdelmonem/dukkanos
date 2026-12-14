<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

use function Pest\Laravel\get;

/**
 * The busiest list screens — the shop list and the sales invoice list —
 * paint their frame and first block from the server, so the first frame
 * no longer waits for app.js, the page chunk and the language file
 * before showing anything.
 *
 * The painted markup is a placeholder: aria-hidden, no links, no field
 * names, no handlers. Vue mounts into #app and replaces it.
 */
/** @return array{0: mixed, 1: mixed} */
function shellOwner(): array
{
    // An owner without 2FA is sent to enrollment, so the helper that
    // satisfies it is the one that reaches these pages.
    $owner = actingAsOwner();
    $business = createBusinessFor($owner, ['name' => 'محل الهيكل']);

    return [$owner, $business];
}

it('paints the shop list with its real names', function (): void {
    [$owner, $business] = shellOwner();

    $html = (string) get('/businesses')->assertOk()->getContent();

    expect($html)->toContain('data-app-shell')
        ->and($html)->toContain(__('business.my_businesses'))
        ->and($html)->toContain('محل الهيكل');
});

it('paints the sales invoice list with its columns', function (): void {
    [$owner, $business] = shellOwner();

    $html = (string) get("/businesses/{$business->id}/sales/invoices")
        ->assertOk()
        ->getContent();

    expect($html)->toContain('data-app-shell')
        ->and($html)->toContain(__('sales.invoices'))
        ->and($html)->toContain(__('sales.document_number'))
        ->and($html)->toContain(__('sales.outstanding'));
});

it('leaves every other screen to the app', function (): void {
    [$owner, $business] = shellOwner();

    // The dashboard is measured slower with a painted placeholder
    // (its real largest block always paints bigger and later), so it
    // is one of the screens left to the app.
    foreach (["/businesses/{$business->id}/dashboard", "/businesses/{$business->id}/expenses"] as $url) {
        $html = (string) get($url)->assertOk()->getContent();

        expect($html)->not->toContain('data-app-shell');
    }

    $html = (string) get("/businesses/{$business->id}/expenses")
        ->assertOk()
        ->getContent();

    expect($html)->not->toContain('data-login-shell');
});

it('keeps the painted frames out of reach of a form or a crawler', function (): void {
    [$owner, $business] = shellOwner();

    foreach (['/businesses', "/businesses/{$business->id}/sales/invoices"] as $url) {
        $html = (string) get($url)->assertOk()->getContent();

        expect($html)->toContain('data-app-shell aria-hidden="true"')
            ->and($html)->not->toContain('<form');
    }
});

it('leaves the settings screen to the app', function (): void {
    [$owner, $business] = shellOwner();

    // Painted, the placeholder heading was smaller than the real one
    // and the largest paint moved from 1.1 s to 3.6 s, so settings is
    // back on the plain path.
    $html = (string) get("/businesses/{$business->id}/settings/edit")->assertOk()->getContent();

    expect($html)->not->toContain('data-app-shell');
});

it('paints the members screen with its invite card', function (): void {
    [$owner, $business] = shellOwner();

    $html = (string) get("/businesses/{$business->id}/members")->assertOk()->getContent();

    expect($html)->toContain('data-app-shell')
        ->and($html)->toContain(__('members.invite_member'))
        ->and($html)->toContain(__('members.invite_hint_new'));
});
