<?php

declare(strict_types=1);

use App\Modules\Purchasing\Controllers\PriceIntelligenceController;
use App\Modules\Purchasing\Controllers\PurchaseInvoicesController;
use App\Modules\Purchasing\Controllers\PurchaseOrdersController;
use App\Modules\Purchasing\Controllers\PurchaseReceiptsController;
use App\Modules\Purchasing\Controllers\PurchaseReturnsController;
use App\Modules\Purchasing\Controllers\SuggestedPurchasesController;
use App\Modules\Purchasing\Controllers\SupplierPricesController;
use App\Modules\Purchasing\Controllers\SupplierRmasController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'two-factor', 'tenant'])->group(function (): void {
    Route::get('/businesses/{business}/purchasing/invoices', [PurchaseInvoicesController::class, 'index'])
        ->name('businesses.purchasing.invoices.index');
    Route::get('/businesses/{business}/purchasing/invoices/create', [PurchaseInvoicesController::class, 'create'])
        ->name('businesses.purchasing.invoices.create');
    Route::post('/businesses/{business}/purchasing/invoices', [PurchaseInvoicesController::class, 'store'])
        ->name('businesses.purchasing.invoices.store');
    Route::get('/businesses/{business}/purchasing/invoices/product-lookup', [PurchaseInvoicesController::class, 'productLookup'])
        ->name('businesses.purchasing.invoices.product_lookup');
    Route::post('/businesses/{business}/purchasing/invoices/pricing-preview', [PurchaseInvoicesController::class, 'pricingPreview'])
        ->name('businesses.purchasing.invoices.pricing_preview');
    // The list filter's live supplier search: a GET that writes
    // nothing, and it sits before the show route so
    // `supplier-lookup` is never read as a document id.
    Route::get('/businesses/{business}/purchasing/invoices/supplier-lookup', [PurchaseInvoicesController::class, 'supplierLookup'])
        ->name('businesses.purchasing.invoices.supplier-lookup');
    Route::get('/businesses/{business}/purchasing/invoices/{invoice}', [PurchaseInvoicesController::class, 'show'])
        ->whereNumber('invoice')
        ->name('businesses.purchasing.invoices.show');
    Route::get('/businesses/{business}/purchasing/invoices/{invoice}/print', [PurchaseInvoicesController::class, 'print'])
        ->name('businesses.purchasing.invoices.print');
    Route::get('/businesses/{business}/purchasing/invoices/{invoice}/pdf', [PurchaseInvoicesController::class, 'pdf'])
        ->name('businesses.purchasing.invoices.pdf');

    Route::get('/businesses/{business}/purchasing/invoices/{invoice}/edit', [PurchaseInvoicesController::class, 'edit'])
        ->name('businesses.purchasing.invoices.edit');
    Route::put('/businesses/{business}/purchasing/invoices/{invoice}', [PurchaseInvoicesController::class, 'update'])
        ->name('businesses.purchasing.invoices.update');
    Route::delete('/businesses/{business}/purchasing/invoices/{invoice}', [PurchaseInvoicesController::class, 'destroy'])
        ->name('businesses.purchasing.invoices.destroy');
    Route::post('/businesses/{business}/purchasing/invoices/{invoice}/post', [PurchaseInvoicesController::class, 'post'])
        ->name('businesses.purchasing.invoices.post');
    Route::post('/businesses/{business}/purchasing/invoices/{invoice}/cancel', [PurchaseInvoicesController::class, 'cancel'])
        ->name('businesses.purchasing.invoices.cancel');
    Route::post('/businesses/{business}/purchasing/invoices/{invoice}/attachments', [PurchaseInvoicesController::class, 'uploadAttachment'])
        ->name('businesses.purchasing.invoices.attachments.store');
    Route::delete('/businesses/{business}/purchasing/invoices/{invoice}/attachments/{attachment}', [PurchaseInvoicesController::class, 'destroyAttachment'])
        ->name('businesses.purchasing.invoices.attachments.destroy');

    Route::get('/businesses/{business}/purchasing/returns', [PurchaseReturnsController::class, 'index'])
        ->name('businesses.purchasing.returns.index');
    Route::get('/businesses/{business}/purchasing/returns/create', [PurchaseReturnsController::class, 'create'])
        ->name('businesses.purchasing.returns.create');
    Route::post('/businesses/{business}/purchasing/returns', [PurchaseReturnsController::class, 'store'])
        ->name('businesses.purchasing.returns.store');
    // The list filter's live supplier search: a GET that writes
    // nothing, and it sits before the show route so
    // `supplier-lookup` is never read as a document id.
    Route::get('/businesses/{business}/purchasing/returns/supplier-lookup', [PurchaseReturnsController::class, 'supplierLookup'])
        ->name('businesses.purchasing.returns.supplier-lookup');
    Route::get('/businesses/{business}/purchasing/returns/{purchaseReturn}', [PurchaseReturnsController::class, 'show'])
        ->name('businesses.purchasing.returns.show');
    Route::get('/businesses/{business}/purchasing/returns/{purchaseReturn}/edit', [PurchaseReturnsController::class, 'edit'])
        ->name('businesses.purchasing.returns.edit');
    Route::put('/businesses/{business}/purchasing/returns/{purchaseReturn}', [PurchaseReturnsController::class, 'update'])
        ->name('businesses.purchasing.returns.update');
    Route::delete('/businesses/{business}/purchasing/returns/{purchaseReturn}', [PurchaseReturnsController::class, 'destroy'])
        ->name('businesses.purchasing.returns.destroy');
    Route::post('/businesses/{business}/purchasing/returns/{purchaseReturn}/post', [PurchaseReturnsController::class, 'post'])
        ->name('businesses.purchasing.returns.post');

    Route::get('/businesses/{business}/purchasing/price-intelligence', [PriceIntelligenceController::class, 'show'])
        ->name('businesses.purchasing.price_intelligence.show');
    Route::get('/businesses/{business}/purchasing/price-comparison', [PriceIntelligenceController::class, 'report'])
        ->name('businesses.purchasing.price_comparison.index');
    Route::get('/businesses/{business}/purchasing/price-comparison/export', [PriceIntelligenceController::class, 'export'])
        ->name('businesses.purchasing.price_comparison.export');
    Route::post('/businesses/{business}/purchasing/invoices/{invoice}/update-selling-price', [PriceIntelligenceController::class, 'updateSellingPrice'])
        ->name('businesses.purchasing.invoices.update_selling_price');
    Route::post('/businesses/{business}/products/{product}/supplier-prices', [SupplierPricesController::class, 'store'])
        ->name('businesses.products.supplier_prices.store');
    Route::put('/businesses/{business}/products/{product}/supplier-prices/{supplierPrice}', [SupplierPricesController::class, 'update'])
        ->name('businesses.products.supplier_prices.update');
    Route::delete('/businesses/{business}/products/{product}/supplier-prices/{supplierPrice}', [SupplierPricesController::class, 'destroy'])
        ->name('businesses.products.supplier_prices.destroy');

    Route::get('/businesses/{business}/purchasing/rmas', [SupplierRmasController::class, 'index'])
        ->name('businesses.purchasing.rmas.index');
    Route::get('/businesses/{business}/purchasing/rmas/create', [SupplierRmasController::class, 'create'])
        ->name('businesses.purchasing.rmas.create');
    Route::post('/businesses/{business}/purchasing/rmas', [SupplierRmasController::class, 'store'])
        ->name('businesses.purchasing.rmas.store');
    // The list filter's live supplier search: a GET that writes
    // nothing, and it sits before the show route so
    // `supplier-lookup` is never read as a document id.
    Route::get('/businesses/{business}/purchasing/rmas/supplier-lookup', [SupplierRmasController::class, 'supplierLookup'])
        ->name('businesses.purchasing.rmas.supplier-lookup');
    Route::get('/businesses/{business}/purchasing/rmas/{rma}', [SupplierRmasController::class, 'show'])
        ->name('businesses.purchasing.rmas.show');
    Route::get('/businesses/{business}/purchasing/rmas/{rma}/edit', [SupplierRmasController::class, 'edit'])
        ->name('businesses.purchasing.rmas.edit');
    Route::put('/businesses/{business}/purchasing/rmas/{rma}', [SupplierRmasController::class, 'update'])
        ->name('businesses.purchasing.rmas.update');
    Route::delete('/businesses/{business}/purchasing/rmas/{rma}', [SupplierRmasController::class, 'destroy'])
        ->name('businesses.purchasing.rmas.destroy');
    Route::post('/businesses/{business}/purchasing/rmas/{rma}/log', [SupplierRmasController::class, 'log'])
        ->name('businesses.purchasing.rmas.log');
    Route::post('/businesses/{business}/purchasing/rmas/{rma}/send', [SupplierRmasController::class, 'send'])
        ->name('businesses.purchasing.rmas.send');
    Route::post('/businesses/{business}/purchasing/rmas/{rma}/resolve', [SupplierRmasController::class, 'resolve'])
        ->name('businesses.purchasing.rmas.resolve');
    Route::post('/businesses/{business}/purchasing/rmas/{rma}/attachments', [SupplierRmasController::class, 'attach'])
        ->name('businesses.purchasing.rmas.attachments.store');
    Route::delete('/businesses/{business}/purchasing/rmas/{rma}/attachments/{attachment}', [SupplierRmasController::class, 'destroyAttachment'])
        ->name('businesses.purchasing.rmas.attachments.destroy');
    Route::post('/businesses/{business}/purchasing/rmas/{rma}/close', [SupplierRmasController::class, 'close'])
        ->name('businesses.purchasing.rmas.close');

    Route::get('/businesses/{business}/purchasing/suggested', [SuggestedPurchasesController::class, 'index'])
        ->name('businesses.purchasing.suggested.index');
    Route::post('/businesses/{business}/purchasing/suggested/orders', [SuggestedPurchasesController::class, 'createOrder'])
        ->name('businesses.purchasing.suggested.orders.store');

    Route::get('/businesses/{business}/purchasing/orders', [PurchaseOrdersController::class, 'index'])
        ->name('businesses.purchasing.orders.index');
    Route::get('/businesses/{business}/purchasing/orders/create', [PurchaseOrdersController::class, 'create'])
        ->name('businesses.purchasing.orders.create');
    Route::post('/businesses/{business}/purchasing/orders', [PurchaseOrdersController::class, 'store'])
        ->name('businesses.purchasing.orders.store');
    // The list filter's live supplier search: a GET that writes
    // nothing, and it sits before the show route so
    // `supplier-lookup` is never read as a document id.
    Route::get('/businesses/{business}/purchasing/orders/supplier-lookup', [PurchaseOrdersController::class, 'supplierLookup'])
        ->name('businesses.purchasing.orders.supplier-lookup');
    Route::get('/businesses/{business}/purchasing/orders/{order}', [PurchaseOrdersController::class, 'show'])
        ->name('businesses.purchasing.orders.show');
    Route::get('/businesses/{business}/purchasing/orders/{order}/print', [PurchaseOrdersController::class, 'print'])
        ->name('businesses.purchasing.orders.print');
    Route::get('/businesses/{business}/purchasing/orders/{order}/edit', [PurchaseOrdersController::class, 'edit'])
        ->name('businesses.purchasing.orders.edit');
    Route::put('/businesses/{business}/purchasing/orders/{order}', [PurchaseOrdersController::class, 'update'])
        ->name('businesses.purchasing.orders.update');
    Route::delete('/businesses/{business}/purchasing/orders/{order}', [PurchaseOrdersController::class, 'destroy'])
        ->name('businesses.purchasing.orders.destroy');
    Route::post('/businesses/{business}/purchasing/orders/{order}/approve', [PurchaseOrdersController::class, 'approve'])
        ->name('businesses.purchasing.orders.approve');
    Route::post('/businesses/{business}/purchasing/orders/{order}/convert', [PurchaseOrdersController::class, 'convert'])
        ->name('businesses.purchasing.orders.convert');
    Route::post('/businesses/{business}/purchasing/orders/{order}/close', [PurchaseOrdersController::class, 'close'])
        ->name('businesses.purchasing.orders.close');
    Route::post('/businesses/{business}/purchasing/orders/{order}/cancel', [PurchaseOrdersController::class, 'cancel'])
        ->name('businesses.purchasing.orders.cancel');

    Route::get('/businesses/{business}/purchasing/receipts', [PurchaseReceiptsController::class, 'index'])
        ->name('businesses.purchasing.receipts.index');
    Route::get('/businesses/{business}/purchasing/orders/{order}/receipts/create', [PurchaseReceiptsController::class, 'create'])
        ->name('businesses.purchasing.orders.receipts.create');
    Route::post('/businesses/{business}/purchasing/orders/{order}/receipts', [PurchaseReceiptsController::class, 'store'])
        ->name('businesses.purchasing.orders.receipts.store');
    // The list filter's live supplier search: a GET that writes
    // nothing, and it sits before the show route so
    // `supplier-lookup` is never read as a document id.
    Route::get('/businesses/{business}/purchasing/receipts/supplier-lookup', [PurchaseReceiptsController::class, 'supplierLookup'])
        ->name('businesses.purchasing.receipts.supplier-lookup');
    Route::get('/businesses/{business}/purchasing/receipts/{receipt}', [PurchaseReceiptsController::class, 'show'])
        ->name('businesses.purchasing.receipts.show');
    Route::get('/businesses/{business}/purchasing/receipts/{receipt}/edit', [PurchaseReceiptsController::class, 'edit'])
        ->name('businesses.purchasing.receipts.edit');
    Route::put('/businesses/{business}/purchasing/receipts/{receipt}', [PurchaseReceiptsController::class, 'update'])
        ->name('businesses.purchasing.receipts.update');
    Route::delete('/businesses/{business}/purchasing/receipts/{receipt}', [PurchaseReceiptsController::class, 'destroy'])
        ->name('businesses.purchasing.receipts.destroy');
    Route::post('/businesses/{business}/purchasing/receipts/{receipt}/post', [PurchaseReceiptsController::class, 'post'])
        ->name('businesses.purchasing.receipts.post');
});
