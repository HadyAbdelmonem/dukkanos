<?php

declare(strict_types=1);

use App\Shared\Dates\DisplayDate;
use Carbon\CarbonImmutable;

it('formats dates as dd/mm/yyyy and datetimes with the time', function (): void {
    expect(DisplayDate::date('2026-12-03'))->toBe('03/12/2026')
        ->and(DisplayDate::date(CarbonImmutable::parse('2026-01-05 23:59:00')))->toBe('05/01/2026')
        ->and(DisplayDate::date('2026-12-03 14:05:09'))->toBe('03/12/2026')
        ->and(DisplayDate::dateTime('2026-12-03 14:05:09'))->toBe('03/12/2026 14:05')
        ->and(DisplayDate::dateTime(CarbonImmutable::parse('2026-12-03 09:07:00')))->toBe('03/12/2026 09:07')
        ->and(DisplayDate::date(null))->toBeNull()
        ->and(DisplayDate::date(''))->toBe('')
        ->and(DisplayDate::dateTime(null))->toBeNull();
});

it('reformats only exact ISO date/datetime cells', function (): void {
    expect(DisplayDate::cell('2026-12-03'))->toBe('03/12/2026')
        ->and(DisplayDate::cell('2026-12-03 14:05'))->toBe('03/12/2026 14:05')
        ->and(DisplayDate::cell('2026-12-03 14:05:09'))->toBe('03/12/2026 14:05')
        ->and(DisplayDate::cell('2026-12-03T14:05:09+02:00'))->toBe('03/12/2026 14:05')
        // Period keys, money, counts, document numbers and
        // placeholders are not dates and pass through.
        ->and(DisplayDate::cell('2026-12'))->toBe('2026-12')
        ->and(DisplayDate::cell('180.0000'))->toBe('180.0000')
        ->and(DisplayDate::cell('INV-2026-12-03'))->toBe('INV-2026-12-03')
        ->and(DisplayDate::cell('—'))->toBe('—')
        ->and(DisplayDate::cell(null))->toBe('')
        ->and(DisplayDate::cell('2026-02-31'))->toBe('2026-02-31')
        ->and(DisplayDate::cell('03/12/2026'))->toBe('03/12/2026');
});

it('builds period labels and reformats translation params', function (): void {
    expect(DisplayDate::period('2026-12-01', '2026-12-03'))->toBe('01/12/2026 — 03/12/2026')
        ->and(DisplayDate::period('2026-12-02', '2026-12-02', collapseSingleDay: true))->toBe('02/12/2026')
        ->and(DisplayDate::params(['due_date' => '2026-12-05', 'amount' => '50.0000', 'count' => 3]))
        ->toBe(['due_date' => '05/12/2026', 'amount' => '50.0000', 'count' => 3]);
});

it('keeps Blade print/PDF views free of ISO date rendering', function (): void {
    $views = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator(dirname(__DIR__, 3).'/resources/views'),
    );

    foreach ($views as $file) {
        if (! $file->isFile() || ! str_ends_with($file->getFilename(), '.blade.php')) {
            continue;
        }

        $contents = (string) file_get_contents($file->getPathname());
        expect($contents)->not->toContain('toDateString()', $file->getPathname())
            ->and($contents)->not->toContain("format('Y-m-d", $file->getPathname())
            ->and($contents)->not->toContain('dateString()', $file->getPathname());
    }
});
