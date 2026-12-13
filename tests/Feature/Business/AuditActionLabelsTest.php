<?php

declare(strict_types=1);

/**
 * The audit log viewer labels every event with
 * `audit.actions.<action>` and falls back to the raw key with its
 * dots turned into spaces ("sales invoice posted"). Inside an
 * Arabic screen that fallback reads as a half-English row, so
 * every action the code can record needs a label in both
 * locales. This scans the code for the actions it writes.
 */
it('labels every audit action the code can record, in Arabic and English', function (): void {
    $actions = auditRecordedActions();

    expect($actions)->not->toBeEmpty();

    foreach (['ar', 'en'] as $locale) {
        /** @var array<string, string> $labels */
        $labels = (array) trans('audit.actions', [], $locale);

        $missing = array_values(array_diff($actions, array_keys($labels)));

        expect($missing)->toBe([], "audit.actions has no {$locale} label for: ".implode(', ', $missing));
    }
});

it('translates the actions the live log already contains', function (): void {
    // The labels the F2.6 viewer needed after the platform review:
    // every one of these was rendering as a raw English key.
    $checked = [
        'day_close.created' => 'بدء إغلاق اليوم',
        'day_close.locked' => 'قفل اليوم',
        'day_close.backdated_override' => 'تجاوز إغلاق يوم سابق',
        'report.export.requested' => 'طلب تصدير تقرير',
        'report.export.downloaded' => 'تنزيل تقرير مُصدَّر',
        'product_units.created' => 'إضافة وحدة قياس لمنتج',
        'prices.created' => 'إضافة سعر',
        'inventory.adjustment_reversed' => 'عكس تسوية مخزون',
        'hr.transaction_deleted' => 'حذف حركة موارد بشرية',
        'members.sessions_revoked' => 'إنهاء جلسات عضو',
        'accounting.chart_activated' => 'تفعيل دليل حسابات',
        'accounting.chart_deactivated' => 'تعطيل دليل حسابات',
    ];

    // The viewer reads the whole map and indexes it by the stored
    // action, so the label is looked up the same way here (a
    // dotted key would be read as a nested path).
    /** @var array<string, string> $arabic */
    $arabic = (array) trans('audit.actions', [], 'ar');
    /** @var array<string, string> $english */
    $english = (array) trans('audit.actions', [], 'en');

    foreach ($checked as $action => $label) {
        expect($arabic[$action] ?? null)->toBe($label)
            ->and($english[$action] ?? null)->not->toBeNull();
    }
});

/**
 * Every action passed to `AuditLogger::record('…')` anywhere in app/.
 *
 * @return list<string>
 */
function auditRecordedActions(): array
{
    $found = [];

    /** @var SplFileInfo $file */
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path('app'))) as $file) {
        if (! $file->isFile() || $file->getExtension() !== 'php') {
            continue;
        }

        $source = (string) file_get_contents($file->getPathname());

        if (preg_match_all("/AuditLogger::record\(\s*'([a-z0-9_.]+)'/", $source, $matches) > 0) {
            foreach ($matches[1] as $action) {
                $found[$action] = true;
            }
        }
    }

    $actions = array_keys($found);
    sort($actions);

    return $actions;
}
