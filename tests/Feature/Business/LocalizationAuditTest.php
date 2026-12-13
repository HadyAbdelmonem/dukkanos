<?php

declare(strict_types=1);

use App\Modules\Accounting\Services\ReconciliationService;
use App\Modules\Business\Support\DayCloseCategory;
use App\Modules\Business\Support\ReportRegistry;
use Illuminate\Support\Facades\File;

use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\withSession;

/**
 * Localization QA (F12.1, E12.1): the audit that runs on every
 * suite, so a later screen cannot ship untranslated or
 * LTR-broken. Pure file scans + one HTTP round-trip — no
 * database, no business fixture.
 *
 * The survey that set this test up (4 Dec 2026) found lang
 * parity already perfect (45 files each, 0 missing keys) and
 * exactly 2 genuinely missing keys (`app.delete`,
 * `purchasing.total`) — both fixed with this feature, and this
 * test fails if either regresses.
 */
test('lang files are identical in ar and en, with non-empty values', function (): void {
    $arFiles = collect(File::files(lang_path('ar')))->map->getFilename()->sort()->values()->all();
    $enFiles = collect(File::files(lang_path('en')))->map->getFilename()->sort()->values()->all();
    expect($arFiles)->toBe($enFiles);

    foreach ($arFiles as $file) {
        $ar = locFlatten(require lang_path("ar/{$file}"));
        $en = locFlatten(require lang_path("en/{$file}"));

        expect(array_keys($ar))->toBe(array_keys($en), "Key sets differ in {$file}");

        foreach ($ar as $key => $value) {
            expect($value)->toBeString("{$file}: {$key} is not a string")
                ->and(trim($value))->not->toBe('', "{$file}: {$key} is empty");
        }
    }
});

test('every static $t key used in Vue/TS exists in both locales', function (): void {
    $missing = [];

    foreach (locJsFiles() as $path) {
        $content = File::get($path);
        // Static keys only: $t("file.key") / $t('file.key') where
        // the closing quote is followed by `)` or `,` — a key
        // followed by `+` is a concatenation prefix
        // ($t("reconciliation.status_" + row.status)), a dynamic
        // family covered by the next test, not a static key.
        preg_match_all('/\$t\(\s*["\']([a-z][a-z0-9_]*)\.([a-z0-9_.]+)["\']\s*[,)]/', $content, $matches, PREG_SET_ORDER);

        foreach ($matches as $match) {
            [, $file, $key] = $match;
            if (! locHas($file, $key, 'ar') || ! locHas($file, $key, 'en')) {
                $missing[] = "{$file}.{$key} (in ".basename($path).')';
            }
        }
    }

    expect($missing)->toBe([], 'Untranslated $t keys: '.implode(', ', array_unique($missing)));
});

test('every dynamic translation family resolves for its source of truth', function (): void {
    $missing = [];

    // reports.title_<id> for every registry definition.
    foreach (ReportRegistry::definitions() as $definition) {
        foreach (['ar', 'en'] as $locale) {
            if (! locHas('reports', "title_{$definition['id']}", $locale)) {
                $missing[] = "reports.title_{$definition['id']} ({$locale})";
            }
        }
    }

    // reconciliation.status_<status> for every row status the
    // service can emit (scanned from its source).
    $service = File::get((new ReflectionClass(ReconciliationService::class))->getFileName());
    preg_match_all("/'status' => '([a-z_]+)'/", $service, $statusMatches);
    foreach (array_unique($statusMatches[1]) as $status) {
        foreach (['ar', 'en'] as $locale) {
            if (! locHas('reconciliation', "status_{$status}", $locale)) {
                $missing[] = "reconciliation.status_{$status} ({$locale})";
            }
        }
    }

    // reconciliation.exc_type_<type> for every exception type
    // the service emits.
    preg_match_all("/->exception\('([a-z_]+)'/", $service, $excMatches);
    foreach (array_unique($excMatches[1]) as $type) {
        foreach (['ar', 'en'] as $locale) {
            if (! locHas('reconciliation', "exc_type_{$type}", $locale)) {
                $missing[] = "reconciliation.exc_type_{$type} ({$locale})";
            }
        }
    }

    // day_close.category_<category> for every canonical category.
    foreach (DayCloseCategory::CATEGORIES as $category) {
        foreach (['ar', 'en'] as $locale) {
            if (! locHas('day_close', "category_{$category}", $locale)) {
                $missing[] = "day_close.category_{$category} ({$locale})";
            }
        }
    }

    expect($missing)->toBe([], 'Unresolved dynamic keys: '.implode(', ', $missing));
});

test('every static trans/__ key used in PHP/Blade exists in both locales', function (): void {
    $missing = [];

    $files = array_merge(
        File::allFiles(app_path()),
        File::allFiles(resource_path('views')),
    );

    foreach ($files as $file) {
        $content = File::get($file->getPathname());
        // Same static-only rule as the $t check: the closing
        // quote must be followed by `)` or `,` — concatenation
        // prefixes (trans('reports.col_' . $x)) are dynamic.
        preg_match_all('/\b(?:trans|__)\(\s*["\']([a-z][a-z0-9_]*)\.([a-z0-9_.]+)["\']\s*[,)]/', $content, $matches, PREG_SET_ORDER);

        foreach ($matches as $match) {
            [, $namespace, $key] = $match;
            if ($namespace === 'audit' && in_array($key, ['actions', 'entities', 'fields'], true)) {
                continue; // Deliberate PHP-only lookup of the complete audit label maps.
            }
            if (! locHas($namespace, $key, 'ar') || ! locHas($namespace, $key, 'en')) {
                $missing[] = "{$namespace}.{$key} (in ".basename($file->getPathname()).')';
            }
        }
    }

    expect($missing)->toBe([], 'Untranslated PHP keys: '.implode(', ', array_unique($missing)));
});

test('no physical direction utilities in the frontend (RTL uses logical properties)', function (): void {
    $offenders = [];

    // Physical Tailwind utilities: ml-/mr-/pl-/pr-, text-left/
    // text-right, border-l-/border-r-, left-N/right-N positioning.
    // `border-red-…` is a colour, not direction — the dash after
    // the letter is what makes it physical.
    $pattern = '/(?<![\w-])(?:ml|mr|pl|pr)-\S|text-(?:left|right)\b|border-[lr]-|(?<![\w-])(?:left|right)-\d/';

    foreach (locJsFiles() as $path) {
        if (preg_match($pattern, File::get($path), $match)) {
            $offenders[] = basename($path).": {$match[0]}";
        }
    }

    expect($offenders)->toBe([], 'Physical direction utilities: '.implode(', ', $offenders));
});

test('buttons in layouts and ui components have text or an aria-label', function (): void {
    $offenders = [];

    $files = array_merge(
        File::allFiles(resource_path('js/Layouts')),
        File::allFiles(resource_path('js/components/ui')),
    );

    foreach ($files as $file) {
        $content = File::get($file->getPathname());
        preg_match_all('/<button\b[^>]*>(.*?)<\/button>/s', $content, $matches, PREG_SET_ORDER);

        foreach ($matches as $match) {
            [$full, $inner] = $match;
            $hasLabel = str_contains($full, 'aria-label');
            // Strip component tags only — a {{ $t(...) }}
            // interpolation IS the visible label, so it stays.
            $text = trim(strip_tags($inner));
            if (! $hasLabel && $text === '') {
                $offenders[] = basename($file->getPathname());
            }
        }
    }

    expect($offenders)->toBe([], 'Unlabelled icon-only buttons in: '.implode(', ', array_unique($offenders)));
});

test('html dir follows the locale: rtl for Arabic, ltr for English', function (): void {
    withSession(['locale' => 'ar']);
    get('/login')->assertOk()->assertSee('dir="rtl"', false);

    post('/locale/en')->assertRedirect();

    get('/login')->assertOk()->assertSee('dir="ltr"', false);
});

/**
 * Flatten a (possibly nested) lang file to dot-notation keys.
 *
 * @param  array<string, mixed>  $array
 * @return array<string, string>
 */
function locFlatten(array $array, string $prefix = ''): array
{
    $out = [];

    foreach ($array as $key => $value) {
        $full = $prefix === '' ? (string) $key : "{$prefix}.{$key}";

        if (is_array($value)) {
            $out = array_merge($out, locFlatten($value, $full));
        } else {
            $out[$full] = $value;
        }
    }

    return $out;
}

function locHas(string $file, string $key, string $locale): bool
{
    static $cache = [];

    $cache[$locale] ??= [];
    if (! array_key_exists($file, $cache[$locale])) {
        $path = lang_path("{$locale}/{$file}.php");
        $cache[$locale][$file] = is_file($path) ? locFlatten(require $path) : [];
    }

    return array_key_exists($key, $cache[$locale][$file]);
}

/** @return list<string> */
function locJsFiles(): array
{
    $files = [];
    foreach (['Pages', 'Layouts', 'Components', 'components', 'utils', 'composables'] as $dir) {
        $path = resource_path("js/{$dir}");
        if (is_dir($path)) {
            foreach (File::allFiles($path) as $file) {
                $files[] = $file->getPathname();
            }
        }
    }

    return $files;
}
