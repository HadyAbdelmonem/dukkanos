<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Support;

use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Models\Brand;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\Unit;
use App\Modules\Parties\Models\Supplier;
use App\Shared\Arabic\ArabicNormalizer;

/**
 * One parsed import row (F3.7): the raw cell values, the
 * resolved references (category/brand/unit) and the
 * per-row validation errors. Validation never writes —
 * the same rules run in the dry-run preview and in the
 * queued apply, so a row the preview called valid cannot
 * silently fail differently at apply time (unless the
 * data changed between the two — then the apply records
 * the failure in the error file).
 */
final class CatalogImportRow
{
    public function __construct(
        public readonly int $number,
        public readonly ?string $nameAr,
        public readonly ?string $nameEn,
        public readonly ?string $sku,
        public readonly ?string $barcode,
        public readonly ?string $categoryName,
        public readonly ?string $brandName,
        public readonly ?string $unitName,
        public readonly ?string $price,
        /** @var array<int, string> */
        public readonly array $aliases,
        public readonly ?string $supplierCode,
        public readonly ?string $supplierName,
        public readonly ?int $supplierId,
    ) {}

    /**
     * @param  array<int, mixed>  $cells  Zero-indexed row cells.
     */
    public static function fromCells(int $number, array $cells): self
    {
        $cell = fn (int $index): ?string => self::clean($cells[$index] ?? null);

        $aliases = [];
        $aliasesCell = $cell(CatalogSpreadsheetService::COL_ALIASES);
        if ($aliasesCell !== null) {
            foreach (explode(';', $aliasesCell) as $alias) {
                $alias = trim($alias);
                if ($alias !== '') {
                    $aliases[] = $alias;
                }
            }
        }

        $supplierId = $cell(CatalogSpreadsheetService::COL_SUPPLIER_ID);
        $supplierId = $supplierId !== null && ctype_digit($supplierId) ? (int) $supplierId : null;

        return new self(
            number: $number,
            nameAr: $cell(CatalogSpreadsheetService::COL_NAME_AR),
            nameEn: $cell(CatalogSpreadsheetService::COL_NAME_EN),
            sku: $cell(CatalogSpreadsheetService::COL_SKU),
            barcode: $cell(CatalogSpreadsheetService::COL_BARCODE),
            categoryName: $cell(CatalogSpreadsheetService::COL_CATEGORY),
            brandName: $cell(CatalogSpreadsheetService::COL_BRAND),
            unitName: $cell(CatalogSpreadsheetService::COL_UNIT),
            price: $cell(CatalogSpreadsheetService::COL_PRICE),
            aliases: $aliases,
            supplierCode: $cell(CatalogSpreadsheetService::COL_SUPPLIER_CODE),
            supplierName: $cell(CatalogSpreadsheetService::COL_SUPPLIER_NAME),
            supplierId: $supplierId,
        );
    }

    private static function clean(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    /**
     * Validate the row against the business's data.
     *
     * @return array<int, string> Error messages (empty = valid).
     */
    public function errors(Business $business): array
    {
        $errors = [];

        if ($this->nameAr === null || ArabicNormalizer::normalize($this->nameAr) === '') {
            $errors[] = trans('catalog.import_name_ar_required');
        }

        if ($this->sku === null || ! preg_match('/^[A-Za-z0-9\-_.]+$/', $this->sku) || mb_strlen($this->sku) > 50) {
            $errors[] = trans('catalog.import_sku_invalid');
        }

        if ($this->barcode !== null && ! preg_match('/^\d{8,14}$/', $this->barcode)) {
            $errors[] = trans('catalog.import_barcode_invalid');
        }

        if ($this->categoryName === null || ! $this->category($business)) {
            $errors[] = trans('catalog.import_category_not_found');
        }

        if ($this->unitName === null || ! $this->unit($business)) {
            $errors[] = trans('catalog.import_unit_not_found');
        }

        if ($this->price !== null) {
            if (! preg_match('/^\d+(\.\d{1,4})?$/', $this->price) || bccomp($this->price, '0', 4) < 0) {
                $errors[] = trans('catalog.import_price_invalid');
            }
        }

        if ($this->supplierId !== null && ! Supplier::query()->where('business_id', $business->getKey())->whereKey($this->supplierId)->exists()) {
            $errors[] = trans('catalog.import_supplier_not_found');
        }

        return $errors;
    }

    public function isValid(Business $business): bool
    {
        return $this->errors($business) === [];
    }

    public function category(Business $business): ?Category
    {
        if ($this->categoryName === null) {
            return null;
        }

        return Category::query()
            ->where('business_id', $business->getKey())
            ->where('name_ar', $this->categoryName)
            ->first();
    }

    public function brand(Business $business): ?Brand
    {
        if ($this->brandName === null) {
            return null;
        }

        return Brand::query()
            ->where('business_id', $business->getKey())
            ->where('name', $this->brandName)
            ->first();
    }

    public function unit(Business $business): ?Unit
    {
        if ($this->unitName === null) {
            return null;
        }

        return Unit::query()
            ->where('business_id', $business->getKey())
            ->where('name_ar', $this->unitName)
            ->first();
    }
}
