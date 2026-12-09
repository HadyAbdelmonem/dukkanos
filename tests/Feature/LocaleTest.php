<?php

use function Pest\Laravel\get;
use function Pest\Laravel\post;

// F1.4 / E1.5 — locale switch (Arabic RTL default, English LTR).
// The switch only writes the `locale` session key; it never touches stored
// business data (there is no business data yet, and the switch has no other
// side effects to observe).

it('renders the home page in Arabic RTL by default', function () {
    get('/login')
        ->assertOk()
        ->assertSee('lang="ar"', false)
        ->assertSee('dir="rtl"', false);
});

it('switches locale to English and back', function () {
    // Establish a session (and a CSRF token) first, then switch with it.
    get('/login');
    post('/locale/en', ['_token' => session()->token()])->assertRedirect('/login');

    get('/login')
        ->assertOk()
        ->assertSee('lang="en"', false)
        ->assertSee('dir="ltr"', false);

    post('/locale/ar', ['_token' => session()->token()])->assertRedirect('/login');

    get('/login')
        ->assertOk()
        ->assertSee('lang="ar"', false)
        ->assertSee('dir="rtl"', false);
});

it('rejects an unknown locale and keeps the current one', function () {
    get('/login');
    post('/locale/xx', ['_token' => session()->token()])->assertNotFound();

    get('/login')
        ->assertOk()
        ->assertSee('lang="ar"', false);
});

it('stores only the locale key in the session', function () {
    get('/login');
    post('/locale/en', ['_token' => session()->token()])->assertRedirect('/login');

    expect(session()->get('locale'))->toBe('en');
});

// Regression: a bare value with no key in a lang file (lang/ar/catalog.php
// carried a stray `'الكتالوج',` line since F3.1, and the same in en) makes
// the laravel-vue-i18n Vite plugin mangle the WHOLE namespace when it
// converts the PHP files to lang/php_{locale}.json — `catalog.products`
// came out as `catalog.0.catalog`, `catalog.1.roll_cut_positive`, ...,
// so every $t('catalog.*') in the frontend rendered the raw key
// (business page pills, Products page title, Categories/Brands table
// headers). The PHP translator itself is unaffected — a keyed lookup
// still works — so the guard must be structural. The rule is precise:
// a numeric key is only a problem when it carries a bare STRING value
// inside an array that also has string keys (a stray line slipped among
// keyed entries). Purely numeric arrays are legitimate lists
// (digest.weekdays 0–6), and numeric keys mapping to arrays are
// legitimate too (errors.php 403/404/419/500 → title/message).
it('every lang file has no bare string value among keyed entries', function () {
    $bad = [];

    $check = function (array $data, string $path) use (&$check, &$bad): void {
        $hasStringKey = false;
        foreach ($data as $key => $value) {
            if (is_string($key)) {
                $hasStringKey = true;
            }
        }

        foreach ($data as $key => $value) {
            if (is_int($key) && is_string($value) && $hasStringKey) {
                $bad[] = "{$path} (bare value '{$value}')";
            }

            if (is_array($value)) {
                $check($value, "{$path}.{$key}");
            }
        }
    };

    foreach (glob(base_path('lang/ar/*.php')) as $file) {
        $data = require $file;
        expect($data)->toBeArray("{$file} must return an array");
        $check($data, basename($file));
    }

    foreach (glob(base_path('lang/en/*.php')) as $file) {
        $data = require $file;
        expect($data)->toBeArray("{$file} must return an array");
        $check($data, basename($file));
    }

    expect($bad)->toBeEmpty('lang files with bare string values: '.implode(', ', $bad));
});

it('the catalog keys used by the frontend resolve in both locales', function () {
    app()->setLocale('ar');
    expect(__('catalog.products'))->toBe('المنتجات');
    expect(__('catalog.categories'))->toBe('التصنيفات');
    expect(__('catalog.brands'))->toBe('الماركات');

    app()->setLocale('en');
    expect(__('catalog.products'))->toBe('Products');
    expect(__('catalog.categories'))->toBe('Categories');
    expect(__('catalog.brands'))->toBe('Brands');
});

it('the party empty-state keys and chart name key resolve in both locales', function () {
    app()->setLocale('ar');
    expect(__('parties.no_customer_contacts'))->toBe('لا توجد جهات اتصال بعد.');
    expect(__('parties.no_customer_addresses'))->toBe('لا توجد عناوين بعد.');
    expect(__('parties.no_supplier_contacts'))->toBe('لا توجد جهات اتصال بعد.');
    expect(__('parties.no_supplier_addresses'))->toBe('لا توجد عناوين بعد.');
    expect(__('parties.no_supplier_product_codes'))->toBe('لا توجد أكواد مورد بعد.');
    expect(__('accounting.chart_name_en'))->toBe('الاسم بالإنجليزية');

    app()->setLocale('en');
    expect(__('parties.no_customer_contacts'))->toBe('No contacts yet.');
    expect(__('parties.no_customer_addresses'))->toBe('No addresses yet.');
    expect(__('parties.no_supplier_contacts'))->toBe('No contacts yet.');
    expect(__('parties.no_supplier_addresses'))->toBe('No addresses yet.');
    expect(__('parties.no_supplier_product_codes'))->toBe('No supplier product codes yet.');
    expect(__('accounting.chart_name_en'))->toBe('Name (English)');
});
