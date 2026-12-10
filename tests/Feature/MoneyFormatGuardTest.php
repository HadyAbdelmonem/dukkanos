<?php

declare(strict_types=1);

use App\Shared\Money\MoneyFormatter;
use Illuminate\Support\Facades\Blade;

/**
 * Fix-v2 item 5 guard: one money format (2 decimals) across the app.
 *
 * Scans every Vue/TS page and Blade view for explicit 4-decimal
 * formatting. Documented exceptions (NOT money amounts, or not
 * display formatting):
 *  - Catalog/CableRolls/Create.vue: cost per metre (unit cost, 4dp).
 *  - Business/LandedCost/Create.vue `row.basis`: allocation basis,
 *    which is quantity / weight / volume / value depending on the
 *    method — not a money amount.
 *  - Business/Collections/Show.vue `share.toFixed(4)`: allocation
 *    amount submitted to the API (storage scale), never displayed.
 *  - Business/Sales/SalesReturnShow.vue `netDue`: internal value fed
 *    into money(), which renders 2 decimals.
 */
const MONEY_FORMAT_EXCEPTIONS = [
    'resources/js/Pages/Catalog/CableRolls/Create.vue',
    'resources/js/Pages/Business/Collections/Show.vue',
    'resources/js/Pages/Business/Sales/SalesReturnShow.vue',
];

it('formats money with exactly two decimals in the Blade helper', function () {
    expect(MoneyFormatter::format('45.0000'))->toBe('45.00')
        ->and(MoneyFormatter::format('102.6000', 'EGP'))->toBe('102.60 EGP')
        ->and(MoneyFormatter::format('1250.5'))->toBe('1,250.50')
        ->and(MoneyFormatter::format('-1234567.895'))->toBe('-1,234,567.90')
        ->and(MoneyFormatter::format('0'))->toBe('0.00')
        ->and(MoneyFormatter::format(null))->toBe('—')
        ->and(MoneyFormatter::format(''))->toBe('—');
});

it('renders the @money Blade directive with two decimals', function () {
    expect(Blade::render('@money($amount, $currency)', [
        'amount' => '45.0000',
        'currency' => 'EGP',
    ]))->toBe('45.00 EGP');
});

it('has no page or view formatting money with four decimals', function () {
    $patterns = [
        '/\.toFixed\(\s*4\s*\)/',
        '/\.toDecimalPlaces\(\s*4\s*\)/',
        '/(?:minimum|maximum)FractionDigits:\s*4/',
        '/number_format\([^;]*?,\s*4\s*[,)]/',
        '/%\.4f/',
    ];

    $roots = [
        base_path('resources/js'),
        base_path('resources/views'),
    ];

    $offenders = [];
    $scanned = 0;

    foreach ($roots as $root) {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
        );

        foreach ($iterator as $file) {
            if (! $file->isFile()) {
                continue;
            }

            $path = $file->getPathname();
            if (! preg_match('/\.(vue|ts|blade\.php)$/', $path)) {
                continue;
            }
            if (str_contains($path, '__tests__')) {
                continue;
            }

            $relative = str_replace(base_path().'/', '', $path);
            $scanned++;

            $lines = file($path) ?: [];
            foreach ($lines as $index => $line) {
                foreach ($patterns as $pattern) {
                    if (! preg_match($pattern, $line)) {
                        continue;
                    }
                    if (in_array($relative, MONEY_FORMAT_EXCEPTIONS, true)) {
                        continue;
                    }
                    // Landed-cost allocation basis is not money (see header).
                    if ($relative === 'resources/js/Pages/Business/LandedCost/Create.vue'
                        && str_contains($line, 'row.basis')) {
                        continue;
                    }
                    $offenders[] = $relative.':'.($index + 1).' '.trim($line);
                }
            }
        }
    }

    // Blade print/receipt views must not print a raw money field
    // either (that is how "45.0000" reached the invoice print):
    // money goes through @money. The generic report export renders
    // pre-formatted cells of mixed type, so it is excluded.
    $moneyFields = 'opening_balance|expected_close|actual_close|variance|closing_balance|debit|credit|running_balance|agreed_unit_cost|expenses|gross_profit|receivables|payables|balance|unit_cost|unit_price|discount_amount|tax_amount|line_total|amount|applied_amount|refunded_amount|forfeited_amount|total_amount|subtotal_amount|value_amount|cost_amount|change_due|net_sales|total';
    $bladeIterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator(base_path('resources/views'), FilesystemIterator::SKIP_DOTS),
    );
    foreach ($bladeIterator as $file) {
        if (! $file->isFile() || ! str_ends_with($file->getPathname(), '.blade.php')) {
            continue;
        }
        $relative = str_replace(base_path().'/', '', $file->getPathname());
        if (str_contains($relative, 'export-pdf')) {
            continue;
        }
        foreach (file($file->getPathname()) ?: [] as $index => $line) {
            if (preg_match("/\{\{\s*\$[\w\->\?\[\]']*(?:".$moneyFields.")\s*\}\}/", $line)
                || preg_match('/\{\{\s*\$(?:allocatedAmount|outstandingAmount|totalAmount|totalValue)\b/', $line)) {
                $offenders[] = $relative.':'.($index + 1).' raw money: '.trim($line);
            }
        }
    }

    expect($scanned)->toBeGreaterThan(200)
        ->and($offenders)->toBe([]);
});
