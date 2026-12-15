<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Models\Brand;
use App\Modules\Catalog\Models\CatalogImport;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Support\CatalogImportRow;
use App\Modules\Catalog\Support\DuplicateDetector;
use App\Modules\Catalog\Support\ProductSearchTextService;
use App\Modules\Catalog\Support\SeedDefaultPriceList;
use App\Modules\Identity\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;

/**
 * Apply ONE import row (F3.7). Runs inside the caller's
 * transaction (the job wraps each row in its own DB
 * transaction — a failing row rolls back only itself).
 *
 * Outcome: 'created' | 'updated' | 'skipped' — the row
 * is never silently dropped: the caller records the
 * outcome, and a row that cannot be applied throws a
 * ValidationException whose messages land in the error
 * file.
 *
 * Duplicate rules (plan §0.4): SKU/barcode match →
 * skip / update / create-fails by `duplicate_mode`;
 * name-only match → alias redirect in skip/update,
 * new product in create.
 */
final class ApplyCatalogImportRowAction extends Action
{
    protected function handle(mixed ...$args): string
    {
        /** @var Business $business */
        /** @var CatalogImportRow $row */
        /** @var string $duplicateMode */
        /** @var User $actor */
        [$business, $row, $duplicateMode, $actor] = $args;

        $errors = $row->errors($business);
        if ($errors !== []) {
            throw ValidationException::withMessages(['row' => $errors]);
        }

        $existing = $this->findBySkuOrBarcode($business, $row);

        if ($existing !== null) {
            return match ($duplicateMode) {
                CatalogImport::DUPLICATE_UPDATE => $this->updateProduct($business, $existing, $row, $actor),
                CatalogImport::DUPLICATE_CREATE => throw ValidationException::withMessages([
                    'row' => [trans('catalog.import_sku_taken')],
                ]),
                default => 'skipped',
            };
        }

        $nameDuplicate = $this->findByName($business, $row);

        if ($nameDuplicate !== null && $duplicateMode !== CatalogImport::DUPLICATE_CREATE) {
            // Alias redirect (F3.6's mechanism): the imported
            // name becomes an alias of the existing product
            // instead of a second product.
            $this->addAliasRedirect($nameDuplicate, $row, $actor);

            if ($duplicateMode === CatalogImport::DUPLICATE_UPDATE) {
                return $this->updateProduct($business, $nameDuplicate, $row, $actor);
            }

            return 'skipped';
        }

        $this->createProduct($business, $row, $actor);

        return 'created';
    }

    private function findBySkuOrBarcode(Business $business, CatalogImportRow $row): ?Product
    {
        $query = Product::query()->where('business_id', $business->getKey());

        $query->where(function ($q) use ($row): void {
            $q->whereRaw('LOWER(sku) = ?', [mb_strtolower((string) $row->sku)]);

            if ($row->barcode !== null) {
                $q->orWhere('barcode', $row->barcode);
            }
        });

        return $query->first();
    }

    private function findByName(Business $business, CatalogImportRow $row): ?Product
    {
        if ($row->nameAr === null) {
            return null;
        }

        // Reuse the F3.6 detector on an in-memory product:
        // SKU/barcode matches were already excluded above,
        // so any candidate here is a name match. A plain
        // `new Product` — NOT the factory — because the
        // factory's definition burns Faker's unique word
        // pool (one nested Category per probe) and a
        // 250-row import exhausts it.
        $probe = new Product([
            'business_id' => $business->getKey(),
            'name_ar' => $row->nameAr,
            'name_en' => $row->nameEn,
            'sku' => $row->sku,
            'barcode' => $row->barcode,
        ]);

        return app(DuplicateDetector::class)->candidatesFor($probe)->first();
    }

    private function createProduct(Business $business, CatalogImportRow $row, User $actor): Product
    {
        $product = app(CreateProductAction::class)($business, [
            'name_ar' => $row->nameAr,
            'name_en' => $row->nameEn,
            'category_id' => $this->categoryId($business, $row),
            'brand_id' => $this->brandId($business, $row),
            'sku' => $row->sku,
            'barcode' => $row->barcode,
            'default_supplier_id' => $row->supplierId,
        ], $actor);

        $this->attachExtras($business, $product, $row, $actor);

        return $product;
    }

    private function updateProduct(Business $business, Product $product, CatalogImportRow $row, User $actor): string
    {
        $product->update([
            'name_ar' => $row->nameAr,
            'name_en' => $row->nameEn,
            'category_id' => $this->categoryId($business, $row),
            'brand_id' => $this->brandId($business, $row),
            'barcode' => $row->barcode,
            'default_supplier_id' => $row->supplierId,
        ]);

        $this->attachExtras($business, $product->fresh(), $row, $actor);

        app(ProductSearchTextService::class)->rebuild($product->fresh());

        return 'updated';
    }

    /**
     * Base unit (first assignment is the base), Retail
     * price, aliases and supplier code.
     */
    private function attachExtras(Business $business, Product $product, CatalogImportRow $row, User $actor): void
    {
        $unit = $row->unit($business);
        if ($unit !== null) {
            app(SetProductUnitAction::class)($product, ['unit_id' => $unit->getKey()], $actor);
        }

        if ($row->price !== null && $unit !== null) {
            $list = app(SeedDefaultPriceList::class)->for($business);
            app(SetProductPriceAction::class)($product, [
                'unit_id' => $unit->getKey(),
                'price_list_id' => $list->getKey(),
                'price' => $row->price,
            ], $actor);
        }

        foreach ($row->aliases as $alias) {
            try {
                app(AddProductAliasAction::class)($product, $alias, $actor);
            } catch (ValidationException) {
                // Taken by another product — the row still
                // succeeds; the alias is skipped.
            }
        }

        if ($row->supplierCode !== null) {
            try {
                app(SetSupplierProductCodeAction::class)($product, [
                    'supplier_id' => $row->supplierId,
                    'supplier_code' => $row->supplierCode,
                    'supplier_name' => $row->supplierName,
                ], $actor);
            } catch (ValidationException) {
                // Taken by another product at the same
                // supplier — the row still succeeds.
            }
        }
    }

    private function addAliasRedirect(Product $existing, CatalogImportRow $row, User $actor): void
    {
        if ($row->nameAr === null) {
            return;
        }

        try {
            app(AddProductAliasAction::class)($existing, $row->nameAr, $actor);
        } catch (ValidationException) {
            // Already an alias (or empty) — the redirect
            // already exists.
        }
    }

    private function categoryId(Business $business, CatalogImportRow $row): int
    {
        // Valid rows always carry a category name (the
        // validator rejects an empty one), so this never
        // returns null in practice.
        $category = $row->category($business);

        if ($category !== null) {
            return (int) $category->getKey();
        }

        // A missing category is auto-created ACTIVE as a
        // top-level category, with the sheet's (normalized)
        // name — same rule as brands, and for the same
        // reason: the row would fail without it, so no row
        // with a new category could ever succeed. The
        // preview lists these categories so the owner can
        // spot a typo before applying.
        try {
            return (int) Category::create([
                'business_id' => $business->getKey(),
                'parent_id' => null,
                'name_ar' => (string) $row->categoryName,
                'name_en' => null,
                'status' => Category::STATUS_ACTIVE,
            ])->getKey();
        } catch (QueryException $e) {
            // Lost a race with another import creating the
            // same category: re-read it instead of failing.
            $category = $row->category($business);

            if ($category !== null) {
                return (int) $category->getKey();
            }

            throw $e;
        }
    }

    private function brandId(Business $business, CatalogImportRow $row): ?int
    {
        if ($row->brandName === null) {
            return null;
        }

        $brand = $row->brand($business);

        if ($brand !== null) {
            return (int) $brand->getKey();
        }

        // A missing brand is auto-created ACTIVE, with the
        // sheet's (normalized) name. Inactive would be
        // self-defeating: product creation rejects inactive
        // brands, so the row would fail and roll the brand
        // back — no row with a new brand could ever succeed.
        // The preview lists these brands so the owner can
        // spot a typo before applying.
        try {
            return (int) Brand::create([
                'business_id' => $business->getKey(),
                'name' => $row->brandName,
                'is_active' => true,
            ])->getKey();
        } catch (QueryException $e) {
            // Lost a race with another import creating the
            // same brand: re-read it instead of failing.
            $brand = $row->brand($business);

            if ($brand !== null) {
                return (int) $brand->getKey();
            }

            throw $e;
        }
    }
}
