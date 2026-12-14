<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

use function Pest\Laravel\get;

/**
 * The screens people open most — the shop dashboard, the shop list and
 * the sales invoice list — paint their frame and first block from the
 * server, so the first frame no longer waits for app.js, the page
 * chunk and the language file before showing anything.
 *
 * The painted markup is a placeholder: aria-hidden, no links, no field
 * names, no handlers. Vue mounts into #app and replaces it.
 */
function shellOwner(): array
{
    // An owner without 2FA is sent to enrollment, so the helper that
    // satisfies it is the one that reaches these pages.
    $owner = actingAsOwner();
    $business = createBusinessFor($owner, ['name' => 'محل الهيكل']);

    return [$owner, $business];
}

it('paints the dashboard frame and its money tiles in the first HTML', function (): void {
    [$owner, $business] = shellOwner();

    $html = (string) get("/businesses/{$business->id}/dashboard")->assertOk()->getContent();

    expect($html)->toContain('data-app-shell')
        ->and($html)->toContain(__('dashboard.title'))
        ->and($html)->toContain(__('dashboard.net_sales'))
        ->and($html)->toContain('محل الهيكل')
        ->and($html)->toContain(__('onboarding.dashboard_hint'));

    // The page object still travels with the HTML, so Inertia hydrates
    // the same page instead of refetching it.
    expect($html)->toContain('data-page="app"');
    preg_match('/<script data-page="app" type="application\/json">(.*?)<\/script>/s', $html, $match);
    $page = json_decode($match[1] ?? '', true);

    expect($page['component'] ?? null)->toBe('Business/Dashboard/Show')
        ->and($page['props']['business']['name'] ?? null)->toBe('محل الهيكل');
});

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

    $html = (string) get("/businesses/{$business->id}/expenses")
        ->assertOk()
        ->getContent();

    expect($html)->not->toContain('data-app-shell')
        ->and($html)->not->toContain('data-login-shell');
});

it('keeps the painted frames out of reach of a form or a crawler', function (): void {
    [$owner, $business] = shellOwner();

    foreach (["/businesses/{$business->id}/dashboard", '/businesses', "/businesses/{$business->id}/sales/invoices"] as $url) {
        $html = (string) get($url)->assertOk()->getContent();

        expect($html)->toContain('data-app-shell aria-hidden="true"')
            ->and($html)->not->toContain('<form');
    }
});
