<?php

declare(strict_types=1);

use App\Modules\Sales\Controllers\CollectionsController;
use App\Modules\Sales\Controllers\SalesInvoicesController;
use App\Modules\Sales\Controllers\SalesLastPriceController;
use App\Modules\Sales\Controllers\SalesOrdersController;
use App\Modules\Sales\Controllers\SalesPosController;
use App\Modules\Sales\Controllers\SalesPricingController;
use App\Modules\Sales\Controllers\SalesQuotationsController;
use App\Modules\Sales\Controllers\SalesReturnsController;
use App\Modules\Sales\Controllers\WarrantiesController;
use App\Modules\Sales\Controllers\WarrantyClaimsController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'two-factor', 'tenant'])->group(function (): void {
    Route::post('/businesses/{business}/sales/pricing/preview', [SalesPricingController::class, 'preview'])
        ->name('businesses.sales.pricing.preview');

    // Last sale price per customer (F8.4):
    // a GET — reading history writes
    // nothing, and the POS/form call it
    // with a plain fetch (no CSRF needed).
    Route::get('/businesses/{business}/sales/last-price', [SalesLastPriceController::class, 'show'])
        ->name('businesses.sales.last-price.show');

    // The POS screen (F8.2): held carts,
    // customer, checkout, receipt.
    Route::get('/businesses/{business}/sales/pos', [SalesPosController::class, 'index'])
        ->name('businesses.sales.pos.index');
    Route::get('/businesses/{business}/sales/pos/lookup', [SalesPosController::class, 'lookup'])
        ->name('businesses.sales.pos.lookup');
    // A GET: parsing a barcode writes
    // nothing, and the POS calls it with a
    // plain fetch (no CSRF token needed).
    Route::get('/businesses/{business}/sales/pos/scale-barcode', [SalesPosController::class, 'parseScaleBarcode'])
        ->name('businesses.sales.pos.scale-barcode');

    // Sales invoices (F8.2): the draft cart,
    // its detail with the Payments and
    // Cash/Account Movements tabs, posting
    // and checkout. F8.3 adds the standalone
    // form (create + draft edit) and the
    // cable-roll picker endpoint.
    Route::get('/businesses/{business}/sales/invoices', [SalesInvoicesController::class, 'index'])
        ->name('businesses.sales.invoices.index');
    Route::post('/businesses/{business}/sales/invoices', [SalesInvoicesController::class, 'store'])
        ->name('businesses.sales.invoices.store');
    Route::get('/businesses/{business}/sales/invoices/create', [SalesInvoicesController::class, 'create'])
        ->name('businesses.sales.invoices.create');
    // A GET: the form's live product lookup
    // writes nothing. It sits before the
    // show route so `product-lookup` is never
    // read as an invoice id.
    Route::get('/businesses/{business}/sales/invoices/product-lookup', [SalesInvoicesController::class, 'productLookup'])
        ->name('businesses.sales.invoices.product-lookup');
    // The list filter's live customer search: a GET that writes
    // nothing, and it sits before the show route so `customer-lookup`
    // is never read as an invoice id.
    Route::get('/businesses/{business}/sales/invoices/customer-lookup', [SalesInvoicesController::class, 'customerLookup'])
        ->name('businesses.sales.invoices.customer-lookup');
    Route::get('/businesses/{business}/sales/invoices/{invoice}/edit', [SalesInvoicesController::class, 'edit'])
        ->name('businesses.sales.invoices.edit');
    Route::get('/businesses/{business}/sales/invoices/{invoice}', [SalesInvoicesController::class, 'show'])
        ->whereNumber('invoice')
        ->name('businesses.sales.invoices.show');
    Route::get('/businesses/{business}/sales/invoices/{invoice}/print', [SalesInvoicesController::class, 'print'])
        ->name('businesses.sales.invoices.print');
    Route::get('/businesses/{business}/sales/invoices/{invoice}/receipt', [SalesInvoicesController::class, 'receipt'])
        ->name('businesses.sales.invoices.receipt');
    Route::get('/businesses/{business}/sales/invoices/{invoice}/pdf', [SalesInvoicesController::class, 'pdf'])
        ->name('businesses.sales.invoices.pdf');
    Route::put('/businesses/{business}/sales/invoices/{invoice}', [SalesInvoicesController::class, 'update'])
        ->name('businesses.sales.invoices.update');
    Route::post('/businesses/{business}/sales/invoices/{invoice}/post', [SalesInvoicesController::class, 'post'])
        ->name('businesses.sales.invoices.post');
    Route::post('/businesses/{business}/sales/invoices/{invoice}/checkout', [SalesInvoicesController::class, 'checkout'])
        ->name('businesses.sales.invoices.checkout');
    Route::post('/businesses/{business}/sales/invoices/{invoice}/cancel', [SalesInvoicesController::class, 'cancel'])
        ->name('businesses.sales.invoices.cancel');
    Route::post('/businesses/{business}/sales/invoices/{invoice}/copy-and-cancel', [SalesInvoicesController::class, 'copyAndCancel'])
        ->name('businesses.sales.invoices.copy-and-cancel');
    // A GET: listing cuttable rolls writes
    // nothing, and the form calls it with a
    // plain fetch (no CSRF token needed).
    Route::get('/businesses/{business}/sales/cable-rolls', [SalesPosController::class, 'cableRolls'])
        ->name('businesses.sales.cable-rolls.index');

    // Quotations (F8.7): the list, the
    // standalone form (create + draft/sent
    // edit), the lifecycle (send/accept/
    // reject/convert), the print view and
    // the draft-only delete.
    Route::get('/businesses/{business}/sales/quotations', [SalesQuotationsController::class, 'index'])
        ->name('businesses.sales.quotations.index');
    Route::post('/businesses/{business}/sales/quotations', [SalesQuotationsController::class, 'store'])
        ->name('businesses.sales.quotations.store');
    Route::get('/businesses/{business}/sales/quotations/create', [SalesQuotationsController::class, 'create'])
        ->name('businesses.sales.quotations.create');
    Route::get('/businesses/{business}/sales/quotations/{quotation}/edit', [SalesQuotationsController::class, 'edit'])
        ->name('businesses.sales.quotations.edit');
    // The list filter's live customer search: a GET that writes
    // nothing, and it sits before the show route so
    // `customer-lookup` is never read as a document id.
    Route::get('/businesses/{business}/sales/quotations/customer-lookup', [SalesQuotationsController::class, 'customerLookup'])
        ->name('businesses.sales.quotations.customer-lookup');
    Route::get('/businesses/{business}/sales/quotations/{quotation}', [SalesQuotationsController::class, 'show'])
        ->whereNumber('quotation')
        ->name('businesses.sales.quotations.show');
    Route::put('/businesses/{business}/sales/quotations/{quotation}', [SalesQuotationsController::class, 'update'])
        ->name('businesses.sales.quotations.update');
    Route::post('/businesses/{business}/sales/quotations/{quotation}/send', [SalesQuotationsController::class, 'send'])
        ->name('businesses.sales.quotations.send');
    Route::post('/businesses/{business}/sales/quotations/{quotation}/accept', [SalesQuotationsController::class, 'accept'])
        ->name('businesses.sales.quotations.accept');
    Route::post('/businesses/{business}/sales/quotations/{quotation}/reject', [SalesQuotationsController::class, 'reject'])
        ->name('businesses.sales.quotations.reject');
    Route::post('/businesses/{business}/sales/quotations/{quotation}/convert', [SalesQuotationsController::class, 'convert'])
        ->name('businesses.sales.quotations.convert');
    Route::post('/businesses/{business}/sales/quotations/{quotation}/convert-to-order', [SalesQuotationsController::class, 'convertToOrder'])
        ->name('businesses.sales.quotations.convert-to-order');
    Route::get('/businesses/{business}/sales/quotations/{quotation}/print', [SalesQuotationsController::class, 'print'])
        ->name('businesses.sales.quotations.print');
    Route::get('/businesses/{business}/sales/quotations/{quotation}/pdf', [SalesQuotationsController::class, 'pdf'])
        ->name('businesses.sales.quotations.pdf');
    Route::delete('/businesses/{business}/sales/quotations/{quotation}', [SalesQuotationsController::class, 'destroy'])
        ->name('businesses.sales.quotations.destroy');

    // Sales orders & deposits (F8.8):
    // draft → confirmed → partially
    // fulfilled → fulfilled / cancelled.
    Route::get('/businesses/{business}/sales/orders', [SalesOrdersController::class, 'index'])
        ->name('businesses.sales.orders.index');
    Route::post('/businesses/{business}/sales/orders', [SalesOrdersController::class, 'store'])
        ->name('businesses.sales.orders.store');
    Route::get('/businesses/{business}/sales/orders/create', [SalesOrdersController::class, 'create'])
        ->name('businesses.sales.orders.create');
    Route::get('/businesses/{business}/sales/orders/{order}/edit', [SalesOrdersController::class, 'edit'])
        ->name('businesses.sales.orders.edit');
    // The list filter's live customer search: a GET that writes
    // nothing, and it sits before the show route so
    // `customer-lookup` is never read as a document id.
    Route::get('/businesses/{business}/sales/orders/customer-lookup', [SalesOrdersController::class, 'customerLookup'])
        ->name('businesses.sales.orders.customer-lookup');
    Route::get('/businesses/{business}/sales/orders/{order}', [SalesOrdersController::class, 'show'])
        ->name('businesses.sales.orders.show');
    Route::put('/businesses/{business}/sales/orders/{order}', [SalesOrdersController::class, 'update'])
        ->name('businesses.sales.orders.update');
    Route::post('/businesses/{business}/sales/orders/{order}/confirm', [SalesOrdersController::class, 'confirm'])
        ->name('businesses.sales.orders.confirm');
    Route::post('/businesses/{business}/sales/orders/{order}/deposit', [SalesOrdersController::class, 'deposit'])
        ->name('businesses.sales.orders.deposit');
    Route::post('/businesses/{business}/sales/orders/{order}/fulfill', [SalesOrdersController::class, 'fulfill'])
        ->name('businesses.sales.orders.fulfill');
    Route::post('/businesses/{business}/sales/orders/{order}/cancel', [SalesOrdersController::class, 'cancel'])
        ->name('businesses.sales.orders.cancel');
    Route::get('/businesses/{business}/sales/orders/{order}/print', [SalesOrdersController::class, 'print'])
        ->name('businesses.sales.orders.print');
    Route::get('/businesses/{business}/sales/orders/{order}/pdf', [SalesOrdersController::class, 'pdf'])
        ->name('businesses.sales.orders.pdf');
    Route::delete('/businesses/{business}/sales/orders/{order}', [SalesOrdersController::class, 'destroy'])
        ->name('businesses.sales.orders.destroy');

    // Sales returns & exchange (F8.9):
    // draft → posted; the settlement
    // (credit / refund / offset) is
    // chosen at posting; an exchange is a
    // return + a new sale, linked.
    Route::get('/businesses/{business}/sales/returns', [SalesReturnsController::class, 'index'])
        ->name('businesses.sales.returns.index');
    Route::post('/businesses/{business}/sales/returns', [SalesReturnsController::class, 'store'])
        ->name('businesses.sales.returns.store');
    // Server preview of return value/tax/total (Batch E):
    // reuses SalesReturnLineBuilder, writes nothing.
    Route::post('/businesses/{business}/sales/returns/preview', [SalesReturnsController::class, 'preview'])
        ->name('businesses.sales.returns.preview');
    Route::get('/businesses/{business}/sales/returns/create', [SalesReturnsController::class, 'create'])
        ->name('businesses.sales.returns.create');
    Route::get('/businesses/{business}/sales/invoices/{invoice}/returnable', [SalesReturnsController::class, 'returnable'])
        ->name('businesses.sales.invoices.returnable');
    Route::get('/businesses/{business}/sales/returns/{salesReturn}/edit', [SalesReturnsController::class, 'edit'])
        ->name('businesses.sales.returns.edit');
    // The list filter's live customer search: a GET that writes
    // nothing, and it sits before the show route so
    // `customer-lookup` is never read as a document id.
    Route::get('/businesses/{business}/sales/returns/customer-lookup', [SalesReturnsController::class, 'customerLookup'])
        ->name('businesses.sales.returns.customer-lookup');
    Route::get('/businesses/{business}/sales/returns/{salesReturn}', [SalesReturnsController::class, 'show'])
        ->name('businesses.sales.returns.show');
    Route::put('/businesses/{business}/sales/returns/{salesReturn}', [SalesReturnsController::class, 'update'])
        ->name('businesses.sales.returns.update');
    Route::post('/businesses/{business}/sales/returns/{salesReturn}/cancel', [SalesReturnsController::class, 'cancel'])
        ->name('businesses.sales.returns.cancel');

    Route::post('/businesses/{business}/sales/returns/{salesReturn}/post', [SalesReturnsController::class, 'post'])
        ->name('businesses.sales.returns.post');
    Route::post('/businesses/{business}/sales/returns/{salesReturn}/exchange-sale', [SalesReturnsController::class, 'exchangeSale'])
        ->name('businesses.sales.returns.exchange-sale');
    Route::post('/businesses/{business}/sales/returns/{salesReturn}/complete-exchange', [SalesReturnsController::class, 'completeExchange'])
        ->name('businesses.sales.returns.complete-exchange');
    Route::get('/businesses/{business}/sales/returns/{salesReturn}/pdf', [SalesReturnsController::class, 'pdf'])
        ->name('businesses.sales.returns.pdf');

    Route::get('/businesses/{business}/sales/returns/{salesReturn}/print', [SalesReturnsController::class, 'print'])
        ->name('businesses.sales.returns.print');
    Route::delete('/businesses/{business}/sales/returns/{salesReturn}', [SalesReturnsController::class, 'destroy'])
        ->name('businesses.sales.returns.destroy');

    // Warranties (F8.15): basic pilot
    // registration/card/lookup and
    // claim-status tracking. A card is
    // created from a posted invoice line;
    // full service tickets are Phase 16.
    Route::get('/businesses/{business}/sales/warranties', [WarrantiesController::class, 'index'])
        ->name('businesses.sales.warranties.index');
    Route::post('/businesses/{business}/sales/warranties', [WarrantiesController::class, 'store'])
        ->name('businesses.sales.warranties.store');
    Route::get('/businesses/{business}/sales/warranties/create', [WarrantiesController::class, 'create'])
        ->name('businesses.sales.warranties.create');
    Route::get('/businesses/{business}/sales/invoices/{invoice}/warranty-lines', [WarrantiesController::class, 'invoiceLines'])
        ->name('businesses.sales.invoices.warranty-lines');
    Route::get('/businesses/{business}/sales/warranties/{warranty}', [WarrantiesController::class, 'show'])
        ->name('businesses.sales.warranties.show');
    Route::put('/businesses/{business}/sales/warranties/{warranty}', [WarrantiesController::class, 'update'])
        ->name('businesses.sales.warranties.update');
    Route::post('/businesses/{business}/sales/warranties/{warranty}/void', [WarrantiesController::class, 'voidWarranty'])
        ->name('businesses.sales.warranties.void');
    Route::get('/businesses/{business}/sales/warranties/{warranty}/print', [WarrantiesController::class, 'print'])
        ->name('businesses.sales.warranties.print');
    Route::post('/businesses/{business}/sales/warranties/{warranty}/claims', [WarrantyClaimsController::class, 'store'])
        ->name('businesses.sales.warranties.claims.store');
    Route::post('/businesses/{business}/sales/warranties/{warranty}/claims/{claim}/status', [WarrantyClaimsController::class, 'changeStatus'])
        ->name('businesses.sales.warranties.claims.status');

    // Collections (F9.6): the overdue worklist, promises to pay,
    // the call log and reminder history. The reports route sits
    // before the customer show route so "reports" is never read
    // as a customer id.
    Route::get('/businesses/{business}/collections', [CollectionsController::class, 'index'])
        ->name('businesses.collections.index');
    Route::get('/businesses/{business}/collections/reports', [CollectionsController::class, 'reports'])
        ->name('businesses.collections.reports');
    Route::get('/businesses/{business}/collections/{customer}', [CollectionsController::class, 'show'])
        ->whereNumber('customer')
        ->name('businesses.collections.show');
    Route::post('/businesses/{business}/collections/payments', [CollectionsController::class, 'storePayment'])
        ->name('businesses.collections.payments.store');
    Route::post('/businesses/{business}/collections/promises', [CollectionsController::class, 'storePromise'])
        ->name('businesses.collections.promises.store');
    Route::post('/businesses/{business}/collections/promises/{promise}/cancel', [CollectionsController::class, 'cancelPromise'])
        ->name('businesses.collections.promises.cancel');
    Route::post('/businesses/{business}/collections/notes', [CollectionsController::class, 'storeNote'])
        ->name('businesses.collections.notes.store');
    Route::post('/businesses/{business}/collections/reminders', [CollectionsController::class, 'storeReminder'])
        ->name('businesses.collections.reminders.store');
    Route::post('/businesses/{business}/collections/reminders/{reminder}/clicked', [CollectionsController::class, 'clicked'])
        ->name('businesses.collections.reminders.clicked');
});
