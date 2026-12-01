<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Support;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

/**
 * The only place that touches PhpSpreadsheet (F3.7):
 * reading import files (xlsx/csv), writing exports and
 * the downloadable Arabic template. One sheet, one row
 * per product — see docs/phase3/07-f3.7-plan.md §0.2.
 */
final class CatalogSpreadsheetService
{
    public const COL_NAME_AR = 0;

    public const COL_NAME_EN = 1;

    public const COL_SKU = 2;

    public const COL_BARCODE = 3;

    public const COL_CATEGORY = 4;

    public const COL_BRAND = 5;

    public const COL_UNIT = 6;

    public const COL_PRICE = 7;

    public const COL_ALIASES = 8;

    public const COL_SUPPLIER_CODE = 9;

    public const COL_SUPPLIER_NAME = 10;

    public const COL_SUPPLIER_ID = 11;

    public const MAX_FILE_BYTES = 10 * 1024 * 1024;

    /** @var array<int, string> */
    public const HEADERS_AR = [
        'الاسم (عربي)',
        'الاسم (إنجليزي)',
        'SKU',
        'باركود',
        'الفئة',
        'العلامة التجارية',
        'الوحدة',
        'سعر البيع',
        'الأسماء البديلة',
        'كود المورد',
        'اسم المنتج عند المورد',
        'رقم المورد',
    ];

    /**
     * Read the first sheet of an xlsx/csv file into rows.
     * Row numbers are the spreadsheet's (header = 1, first
     * data row = 2). Empty rows are skipped.
     *
     * @return array<int, CatalogImportRow> Keyed by row number.
     */
    public function readRows(string $path): array
    {
        $spreadsheet = IOFactory::load($path);
        $sheet = $spreadsheet->getActiveSheet();
        $highestRow = $sheet->getHighestRow();
        $highestColumn = $sheet->getHighestColumn();
        $columnCount = Coordinate::columnIndexFromString($highestColumn);

        $rows = [];
        for ($row = 2; $row <= $highestRow; $row++) {
            $cells = [];
            $empty = true;
            for ($col = 1; $col <= $columnCount; $col++) {
                $value = $sheet->getCell([$col, $row])->getValue();
                $cells[] = $value;
                if ($value !== null && trim((string) $value) !== '') {
                    $empty = false;
                }
            }

            if ($empty) {
                continue;
            }

            $rows[$row] = CatalogImportRow::fromCells($row, $cells);
        }

        return $rows;
    }

    /**
     * Read the header row (row 1) of the first sheet.
     *
     * @return array<int, string>
     */
    public function readHeaders(string $path): array
    {
        $spreadsheet = IOFactory::load($path);
        $sheet = $spreadsheet->getActiveSheet();
        $highestColumn = $sheet->getHighestColumn();
        $columnCount = Coordinate::columnIndexFromString($highestColumn);

        $headers = [];
        for ($col = 1; $col <= $columnCount; $col++) {
            $value = $sheet->getCell([$col, 1])->getValue();
            $headers[] = $value === null ? '' : trim((string) $value);
        }

        return $headers;
    }

    /**
     * Build the downloadable template: Arabic headers on
     * the `products` sheet + an instructions sheet (no
     * example data row — an example row would be imported
     * if the owner forgot to delete it).
     */
    public function buildTemplate(): Spreadsheet
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('products');

        foreach (self::HEADERS_AR as $index => $header) {
            $sheet->setCellValue([$index + 1, 1], $header);
        }

        $instructions = $spreadsheet->createSheet();
        $instructions->setTitle('تعليمات');
        $lines = [
            'تعليمات الاستيراد',
            '1. صف واحد = منتج واحد. الصف الأول هو العناوين — لا تغيّره.',
            '2. الفئة إجبارية ويجب أن تكون موجودة بنفس الاسم في النظام.',
            '3. العلامة التجارية اختيارية؛ إن لم تكن موجودة تُنشأ غير مفعّلة.',
            '4. الوحدة إجبارية ويجب أن تكون موجودة بنفس الاسم في النظام.',
            '5. سعر البيع اختياري (قائمة البيع الافتراضية) — رقم عشري بحد أقصى 4 خانات.',
            '6. الأسماء البديلة اختيارية، مفصولة بعلامة ; .',
            '7. كود المورد واسم المنتج عند المورد ورقم المورد اختيارية (كود واحد لكل صف).',
            '8. الصفوف التي بها خطأ تُرفض ويُرفق تقرير بالأخطاء — باقي الصفوف تُستورد.',
        ];
        foreach ($lines as $index => $line) {
            $instructions->setCellValue([1, $index + 1], $line);
        }

        return $spreadsheet;
    }

    /**
     * Build an export workbook from rows.
     *
     * @param  array<int, array<int, string|null>>  $rows
     */
    public function buildExport(array $rows): Spreadsheet
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('products');

        foreach (self::HEADERS_AR as $index => $header) {
            $sheet->setCellValue([$index + 1, 1], $header);
        }

        $rowNumber = 2;
        foreach ($rows as $row) {
            foreach ($row as $index => $value) {
                $sheet->setCellValue([$index + 1, $rowNumber], $value);
            }
            $rowNumber++;
        }

        return $spreadsheet;
    }

    /**
     * Write a workbook to a temp path in the requested
     * format and return the path.
     */
    public function writeToTemp(Spreadsheet $spreadsheet, string $format): string
    {
        $extension = $format === 'csv' ? 'csv' : 'xlsx';
        $path = tempnam(sys_get_temp_dir(), 'dukkanos-').'.'.$extension;

        $writer = IOFactory::createWriter($spreadsheet, $format === 'csv' ? 'Csv' : 'Xlsx');
        $writer->save($path);

        return $path;
    }

    /**
     * Write the row-level error file (CSV): row number +
     * message per failed row.
     *
     * @param  array<int, array<int, string>>  $errors  Keyed by row number.
     */
    public function writeErrorFile(array $errors): string
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('errors');
        $sheet->setCellValue([1, 1], 'رقم الصف');
        $sheet->setCellValue([2, 1], 'الخطأ');

        $rowNumber = 2;
        foreach ($errors as $row => $messages) {
            $sheet->setCellValue([1, $rowNumber], (string) $row);
            $sheet->setCellValue([2, $rowNumber], implode('؛ ', $messages));
            $rowNumber++;
        }

        return $this->writeToTemp($spreadsheet, 'csv');
    }
}
