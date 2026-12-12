<?php

declare(strict_types=1);

use App\Modules\Catalog\Controllers\BrandController;
use App\Modules\Catalog\Controllers\BulkPriceController;
use App\Modules\Catalog\Controllers\CableRollController;
use App\Modules\Catalog\Controllers\CatalogExportController;
use App\Modules\Catalog\Controllers\CatalogImportController;
use App\Modules\Catalog\Controllers\CatalogSearchController;
use App\Modules\Catalog\Controllers\CategoryController;
use App\Modules\Catalog\Controllers\LabelPrintController;
use App\Modules\Catalog\Controllers\LabelTemplateController;
use App\Modules\Catalog\Controllers\PriceHistoryController;
use App\Modules\Catalog\Controllers\PriceListController;
use App\Modules\Catalog\Controllers\ProductAliasController;
use App\Modules\Catalog\Controllers\ProductAttachmentController;
use App\Modules\Catalog\Controllers\ProductAttributeController;
use App\Modules\Catalog\Controllers\ProductController;
use App\Modules\Catalog\Controllers\ProductMergeController;
use App\Modules\Catalog\Controllers\ProductPriceController;
use App\Modules\Catalog\Controllers\ProductRelationshipController;
use App\Modules\Catalog\Controllers\ProductUnitController;
use App\Modules\Catalog\Controllers\ProductVariantController;
use App\Modules\Catalog\Controllers\ScaleBarcodeController;
use App\Modules\Catalog\Controllers\SupplierProductCodeController;
use App\Modules\Catalog\Controllers\TaxRateController;
use App\Modules\Catalog\Controllers\UnitController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Catalog routes (F3.1)
|--------------------------------------------------------------------------
|
| Required from routes/web.php. All routes are behind `auth`,
| `two-factor` and `tenant`. Records are resolved scoped to the
| acting user's businesses, so a foreign id 404s instead of
| leaking existence.
|
*/

Route::middleware(['auth', 'two-factor', 'tenant'])->group(function (): void {
    Route::get('/businesses/{business}/categories', [CategoryController::class, 'index'])
        ->name('businesses.categories.index');
    Route::post('/businesses/{business}/categories', [CategoryController::class, 'store'])
        ->name('businesses.categories.store');
    Route::get('/businesses/{business}/categories/{category}/edit', [CategoryController::class, 'edit'])
        ->name('businesses.categories.edit');
    Route::patch('/businesses/{business}/categories/{category}', [CategoryController::class, 'update'])
        ->name('businesses.categories.update');
    Route::post('/businesses/{business}/categories/{category}/archive', [CategoryController::class, 'archive'])
        ->name('businesses.categories.archive');

    Route::get('/businesses/{business}/brands', [BrandController::class, 'index'])
        ->name('businesses.brands.index');
    Route::post('/businesses/{business}/brands', [BrandController::class, 'store'])
        ->name('businesses.brands.store');
    Route::get('/businesses/{business}/brands/{brand}/edit', [BrandController::class, 'edit'])
        ->name('businesses.brands.edit');
    Route::patch('/businesses/{business}/brands/{brand}', [BrandController::class, 'update'])
        ->name('businesses.brands.update');
    Route::post('/businesses/{business}/brands/{brand}/archive', [BrandController::class, 'archive'])
        ->name('businesses.brands.archive');

    Route::get('/businesses/{business}/products', [ProductController::class, 'index'])
        ->name('businesses.products.index');
    Route::get('/businesses/{business}/products/create', [ProductController::class, 'create'])
        ->name('businesses.products.create');
    Route::post('/businesses/{business}/products', [ProductController::class, 'store'])
        ->name('businesses.products.store');
    Route::get('/businesses/{business}/products/{product}', [ProductController::class, 'show'])
        ->whereNumber('product')
        ->name('businesses.products.show');
    Route::get('/businesses/{business}/products/{product}/edit', [ProductController::class, 'edit'])
        ->name('businesses.products.edit');
    Route::patch('/businesses/{business}/products/{product}', [ProductController::class, 'update'])
        ->name('businesses.products.update');
    Route::post('/businesses/{business}/products/{product}/archive', [ProductController::class, 'archive'])
        ->name('businesses.products.archive');
    Route::post('/businesses/{business}/products/{product}/restore', [ProductController::class, 'restore'])
        ->name('businesses.products.restore');

    Route::post('/businesses/{business}/products/{product}/variants', [ProductVariantController::class, 'store'])
        ->name('businesses.products.variants.store');
    Route::patch('/businesses/{business}/products/{product}/variants/{variant}', [ProductVariantController::class, 'update'])
        ->name('businesses.products.variants.update');

    Route::post('/businesses/{business}/products/{product}/attributes', [ProductAttributeController::class, 'store'])
        ->name('businesses.products.attributes.store');
    Route::delete('/businesses/{business}/products/{product}/attributes/{attribute}', [ProductAttributeController::class, 'destroy'])
        ->name('businesses.products.attributes.destroy');

    Route::post('/businesses/{business}/products/{product}/aliases', [ProductAliasController::class, 'store'])
        ->name('businesses.products.aliases.store');
    Route::delete('/businesses/{business}/products/{product}/aliases/{alias}', [ProductAliasController::class, 'destroy'])
        ->name('businesses.products.aliases.destroy');

    Route::post('/businesses/{business}/products/{product}/attachments', [ProductAttachmentController::class, 'store'])
        ->name('businesses.products.attachments.store');
    Route::delete('/businesses/{business}/products/{product}/attachments/{attachment}', [ProductAttachmentController::class, 'destroy'])
        ->name('businesses.products.attachments.destroy');

    // Units (F3.2).
    Route::get('/businesses/{business}/units', [UnitController::class, 'index'])
        ->name('businesses.units.index');
    Route::post('/businesses/{business}/units', [UnitController::class, 'store'])
        ->name('businesses.units.store');
    Route::get('/businesses/{business}/units/{unit}/edit', [UnitController::class, 'edit'])
        ->name('businesses.units.edit');
    Route::put('/businesses/{business}/units/{unit}', [UnitController::class, 'update'])
        ->name('businesses.units.update');
    Route::delete('/businesses/{business}/units/{unit}', [UnitController::class, 'destroy'])
        ->name('businesses.units.destroy');

    // Product-unit assignments (F3.2) — edited with the product.
    Route::post('/businesses/{business}/products/{product}/units', [ProductUnitController::class, 'store'])
        ->name('businesses.products.units.store');
    Route::delete('/businesses/{business}/products/{product}/units/{productUnit}', [ProductUnitController::class, 'destroy'])
        ->name('businesses.products.units.destroy');
    Route::post('/businesses/{business}/products/{product}/units/{productUnit}/set-base', [ProductUnitController::class, 'setBase'])
        ->name('businesses.products.units.set-base');

    // Price lists (F3.3).
    Route::get('/businesses/{business}/price-lists', [PriceListController::class, 'index'])
        ->name('businesses.price-lists.index');
    Route::post('/businesses/{business}/price-lists', [PriceListController::class, 'store'])
        ->name('businesses.price-lists.store');
    Route::get('/businesses/{business}/price-lists/{priceList}/edit', [PriceListController::class, 'edit'])
        ->name('businesses.price-lists.edit');
    Route::put('/businesses/{business}/price-lists/{priceList}', [PriceListController::class, 'update'])
        ->name('businesses.price-lists.update');
    Route::post('/businesses/{business}/price-lists/{priceList}/archive', [PriceListController::class, 'archive'])
        ->name('businesses.price-lists.archive');

    // Product prices (F3.3).
    Route::post('/businesses/{business}/products/{product}/prices', [ProductPriceController::class, 'store'])
        ->name('businesses.products.prices.store');
    Route::delete('/businesses/{business}/products/{product}/prices/{productPrice}', [ProductPriceController::class, 'destroy'])
        ->name('businesses.products.prices.destroy');

    // Price history (F3.3).
    Route::get('/businesses/{business}/products/{product}/price-history', [PriceHistoryController::class, 'index'])
        ->name('businesses.products.price-history.index');

    // Catalogue search (F3.4).
    Route::get('/businesses/{business}/search', [CatalogSearchController::class, 'index'])
        ->name('businesses.search.index');
    // Live picker lookup (Batch B).
    Route::get('/businesses/{business}/catalog/product-lookup', [CatalogSearchController::class, 'lookup'])
        ->name('businesses.catalog.product-lookup');

    // Supplier product codes (F3.4).
    Route::post('/businesses/{business}/products/{product}/supplier-codes', [SupplierProductCodeController::class, 'store'])
        ->name('businesses.products.supplier-codes.store');
    Route::delete('/businesses/{business}/products/{product}/supplier-codes/{supplierCode}', [SupplierProductCodeController::class, 'destroy'])
        ->name('businesses.products.supplier-codes.destroy');

    // Catalog import/export (F3.7).
    Route::get('/businesses/{business}/catalog/imports', [CatalogImportController::class, 'index'])
        ->name('businesses.catalog.imports.index');
    Route::post('/businesses/{business}/catalog/imports', [CatalogImportController::class, 'store'])
        ->name('businesses.catalog.imports.store');
    // The template route must precede `{import}` or
    // "template" is captured as an import id.
    Route::get('/businesses/{business}/catalog/imports/template', [CatalogImportController::class, 'template'])
        ->name('businesses.catalog.imports.template');
    Route::get('/businesses/{business}/catalog/imports/{import}', [CatalogImportController::class, 'show'])
        ->name('businesses.catalog.imports.show');
    Route::post('/businesses/{business}/catalog/imports/{import}/apply', [CatalogImportController::class, 'apply'])
        ->name('businesses.catalog.imports.apply');
    Route::get('/businesses/{business}/catalog/imports/{import}/errors', [CatalogImportController::class, 'errorFile'])
        ->name('businesses.catalog.imports.errors');
    Route::get('/businesses/{business}/catalog/export', CatalogExportController::class)
        ->name('businesses.catalog.export');

    // Barcode labels (F3.8).
    Route::get('/businesses/{business}/catalog/labels', [LabelTemplateController::class, 'index'])
        ->name('businesses.catalog.labels.index');
    Route::post('/businesses/{business}/catalog/labels', [LabelTemplateController::class, 'store'])
        ->name('businesses.catalog.labels.store');
    Route::patch('/businesses/{business}/catalog/labels/{template}', [LabelTemplateController::class, 'update'])
        ->name('businesses.catalog.labels.update');
    Route::delete('/businesses/{business}/catalog/labels/{template}', [LabelTemplateController::class, 'destroy'])
        ->name('businesses.catalog.labels.destroy');
    Route::get('/businesses/{business}/catalog/labels/print', LabelPrintController::class)
        ->name('businesses.catalog.labels.print');

    // VAT basics (F3.9).
    Route::get('/businesses/{business}/catalog/tax', [TaxRateController::class, 'index'])
        ->name('businesses.catalog.tax.index');
    Route::post('/businesses/{business}/catalog/tax/rates', [TaxRateController::class, 'store'])
        ->name('businesses.catalog.tax.rates.store');
    Route::post('/businesses/{business}/catalog/tax/rates/{rate}/deactivate', [TaxRateController::class, 'deactivate'])
        ->name('businesses.catalog.tax.rates.deactivate');
    Route::patch('/businesses/{business}/catalog/tax/settings', [TaxRateController::class, 'updateSettings'])
        ->name('businesses.catalog.tax.settings.update');

    // Cable rolls (F3.12).
    Route::get('/businesses/{business}/catalog/cable-rolls', [CableRollController::class, 'index'])
        ->name('businesses.catalog.cable_rolls.index');
    Route::get('/businesses/{business}/catalog/cable-rolls/create', [CableRollController::class, 'create'])
        ->name('businesses.catalog.cable_rolls.create');
    Route::post('/businesses/{business}/catalog/cable-rolls', [CableRollController::class, 'store'])
        ->name('businesses.catalog.cable_rolls.store');
    Route::get('/businesses/{business}/catalog/cable-rolls/{roll}', [CableRollController::class, 'show'])
        ->name('businesses.catalog.cable_rolls.show');
    Route::patch('/businesses/{business}/catalog/cable-rolls/{roll}/status', [CableRollController::class, 'changeStatus'])
        ->name('businesses.catalog.cable_rolls.status');

    // Product relationships (F3.11).
    Route::post('/businesses/{business}/products/{product}/relationships', [ProductRelationshipController::class, 'store'])
        ->name('businesses.products.relationships.store');
    Route::delete('/businesses/{business}/products/{product}/relationships/{relationship}', [ProductRelationshipController::class, 'destroy'])
        ->name('businesses.products.relationships.destroy');

    // Scale barcodes (F3.10).
    Route::get('/businesses/{business}/catalog/scale-barcodes', [ScaleBarcodeController::class, 'index'])
        ->name('businesses.catalog.scale.index');
    Route::patch('/businesses/{business}/catalog/scale-barcodes', [ScaleBarcodeController::class, 'update'])
        ->name('businesses.catalog.scale.update');
    Route::post('/businesses/{business}/catalog/scale-barcodes/parse', [ScaleBarcodeController::class, 'parse'])
        ->name('businesses.catalog.scale.parse');

    // Duplicate merge (F3.6).
    Route::post('/businesses/{business}/products/{product}/merge/{duplicate}', [ProductMergeController::class, 'store'])
        ->name('businesses.products.merge.store');

    // Bulk price updates (F3.3).
    Route::get('/businesses/{business}/bulk-prices', [BulkPriceController::class, 'index'])
        ->name('businesses.bulk-prices.index');
    Route::post('/businesses/{business}/bulk-prices/preview', [BulkPriceController::class, 'preview'])
        ->name('businesses.bulk-prices.preview');
    Route::post('/businesses/{business}/bulk-prices/apply', [BulkPriceController::class, 'apply'])
        ->name('businesses.bulk-prices.apply');
    Route::post('/businesses/{business}/bulk-prices/{batch}/undo', [BulkPriceController::class, 'undo'])
        ->name('businesses.bulk-prices.undo');
});
