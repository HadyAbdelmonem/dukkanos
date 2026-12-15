<?php

declare(strict_types=1);

use App\Modules\Catalog\Support\CatalogSpreadsheetService;
use PhpOffice\PhpSpreadsheet\IOFactory;

it('round-trips Arabic rows through xlsx and csv', function () {
    $service = new CatalogSpreadsheetService;
    $rows = [
        ['لمبة LED موفرة 9 وات', 'LED Lamp 9W', 'LED-9W', '6221001111111', 'تأسيس', null, 'قطعة', '45.5', 'لمبه ليد; سلك', 'SUP-777', 'لمبه ليد 9 وات', '5'],
        ['كابل كهرباء 2.5 مم', 'Cable 2.5mm', 'CAB-2.5', '6221003333333', 'تأسيس', 'Schneider', 'متر', '12', null, null, null, null],
    ];

    foreach (['xlsx', 'csv'] as $format) {
        $path = $service->writeToTemp($service->buildExport($rows), $format);
        $read = $service->readRows($path);

        expect($read)->toHaveCount(2)
            ->and($read[2]->nameAr)->toBe('لمبة LED موفرة 9 وات')
            ->and($read[2]->sku)->toBe('LED-9W')
            ->and($read[2]->price)->toBe('45.5')
            ->and($read[2]->aliases)->toBe(['لمبه ليد', 'سلك'])
            ->and($read[3]->brandName)->toBe('Schneider')
            ->and($read[3]->supplierCode)->toBeNull();

        @unlink($path);
    }
});

it('writes an error file with one line per failed row', function () {
    $service = new CatalogSpreadsheetService;
    $path = $service->writeErrorFile([
        3 => ['الفئة غير موجودة في النظام.'],
        5 => ['الباركود غير صالح (أرقام فقط، 8–14 رقمًا).', 'سعر البيع غير صالح.'],
    ]);

    $spreadsheet = IOFactory::load($path);
    $sheet = $spreadsheet->getActiveSheet();

    // The CSV reader returns numeric cells as numbers.
    expect($sheet->getCell('A2')->getValue())->toBe(3)
        ->and($sheet->getCell('B2')->getValue())->toBe('الفئة غير موجودة في النظام.')
        ->and($sheet->getCell('A3')->getValue())->toBe(5);

    @unlink($path);
});
