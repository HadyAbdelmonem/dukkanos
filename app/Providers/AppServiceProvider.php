<?php

namespace App\Providers;

use App\Models\AuditLog;
use App\Modules\Accounting\Models\AccountingPeriod;
use App\Modules\Accounting\Models\AccountMapping;
use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Policies\AccountingPeriodPolicy;
use App\Modules\Accounting\Policies\AccountMappingPolicy;
use App\Modules\Accounting\Policies\ChartOfAccountPolicy;
use App\Modules\Accounting\Policies\JournalEntryPolicy;
use App\Modules\Business\Models\ApprovalRule;
use App\Modules\Business\Models\Attachment;
use App\Modules\Business\Models\Branch;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Business\Models\BusinessSettings;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\Role;
use App\Modules\Business\Policies\ApprovalRulePolicy;
use App\Modules\Business\Policies\AttachmentPolicy;
use App\Modules\Business\Policies\AuditLogPolicy;
use App\Modules\Business\Policies\BranchPolicy;
use App\Modules\Business\Policies\BusinessMemberPolicy;
use App\Modules\Business\Policies\BusinessPolicy;
use App\Modules\Business\Policies\BusinessSettingsPolicy;
use App\Modules\Business\Policies\CashAccountPolicy;
use App\Modules\Business\Policies\RolePolicy;
use App\Modules\Catalog\Models\Brand;
use App\Modules\Catalog\Models\CableRoll;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\PriceHistory;
use App\Modules\Catalog\Models\PriceList;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductPrice;
use App\Modules\Catalog\Models\TaxRate;
use App\Modules\Catalog\Models\Unit;
use App\Modules\Catalog\Policies\BrandPolicy;
use App\Modules\Catalog\Policies\CableRollPolicy;
use App\Modules\Catalog\Policies\CategoryPolicy;
use App\Modules\Catalog\Policies\PriceHistoryPolicy;
use App\Modules\Catalog\Policies\PriceListPolicy;
use App\Modules\Catalog\Policies\ProductPolicy;
use App\Modules\Catalog\Policies\ProductPricePolicy;
use App\Modules\Catalog\Policies\TaxRatePolicy;
use App\Modules\Catalog\Policies\UnitPolicy;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Policies\WarehousePolicy;
use App\Modules\Parties\Models\Customer;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Parties\Policies\CustomerPolicy;
use App\Modules\Parties\Policies\SupplierPolicy;
use App\Modules\Payments\Models\InternalTransfer;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentMethod;
use App\Modules\Payments\Policies\InternalTransferPolicy;
use App\Modules\Payments\Policies\PaymentMethodPolicy;
use App\Modules\Payments\Policies\PaymentPolicy;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Models\PurchaseReceipt;
use App\Modules\Purchasing\Models\PurchaseReturn;
use App\Modules\Purchasing\Models\SupplierRma;
use App\Modules\Purchasing\Policies\PurchaseInvoicePolicy;
use App\Modules\Purchasing\Policies\PurchaseOrderPolicy;
use App\Modules\Purchasing\Policies\PurchaseReceiptPolicy;
use App\Modules\Purchasing\Policies\PurchaseReturnPolicy;
use App\Modules\Purchasing\Policies\SupplierRmaPolicy;
use App\Modules\Purchasing\Services\RegisterPurchaseInvoiceAllocatable;
use App\Modules\Sales\Models\Quotation;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Models\SalesReturn;
use App\Modules\Sales\Models\Warranty;
use App\Modules\Sales\Policies\QuotationPolicy;
use App\Modules\Sales\Policies\SalesInvoicePolicy;
use App\Modules\Sales\Policies\SalesOrderPolicy;
use App\Modules\Sales\Policies\SalesPricingPolicy;
use App\Modules\Sales\Policies\SalesReturnPolicy;
use App\Modules\Sales\Policies\WarrantyPolicy;
use App\Modules\Sales\Services\RegisterSalesInvoiceAllocatable;
use App\Modules\Sales\Services\SalesPricingService;
use App\Shared\LinkedRecords\LinkedRecordsRegistry;
use App\Shared\LinkedRecords\Resolvers\CashAccountLinkedRecords;
use App\Shared\LinkedRecords\Resolvers\CashAccountMovementLinkedRecords;
use App\Shared\LinkedRecords\Resolvers\CashReconciliationLinkedRecords;
use App\Shared\LinkedRecords\Resolvers\InternalTransferLinkedRecords;
use App\Shared\LinkedRecords\Resolvers\JournalEntryLinkedRecords;
use App\Shared\LinkedRecords\Resolvers\PartyLinkedRecords;
use App\Shared\LinkedRecords\Resolvers\PaymentLinkedRecords;
use App\Shared\LinkedRecords\Resolvers\SalesInvoiceLinkedRecords;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Tenant context (F2.5, ADR-002): one resolved business per
        // request, shared by the middleware, the global scope, and
        // any service that needs it.
        $this->app->singleton(TenantContext::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Business policies (F2.3, F2.4). Module models are not
        // auto-discovered by Laravel's policy guesser, so they are
        // registered explicitly.
        Gate::policy(Business::class, BusinessPolicy::class);
        Gate::policy(BusinessSettings::class, BusinessSettingsPolicy::class);
        Gate::policy(Branch::class, BranchPolicy::class);
        Gate::policy(BusinessMember::class, BusinessMemberPolicy::class);
        Gate::policy(Role::class, RolePolicy::class);
        Gate::policy(AuditLog::class, AuditLogPolicy::class);
        Gate::policy(Attachment::class, AttachmentPolicy::class);
        Gate::policy(CashAccount::class, CashAccountPolicy::class);
        Gate::policy(ApprovalRule::class, ApprovalRulePolicy::class);
        Gate::policy(Category::class, CategoryPolicy::class);
        Gate::policy(Brand::class, BrandPolicy::class);
        Gate::policy(Product::class, ProductPolicy::class);
        Gate::policy(TaxRate::class, TaxRatePolicy::class);
        Gate::policy(CableRoll::class, CableRollPolicy::class);
        Gate::policy(Unit::class, UnitPolicy::class);
        Gate::policy(PriceList::class, PriceListPolicy::class);
        Gate::policy(ProductPrice::class, ProductPricePolicy::class);
        Gate::policy(PriceHistory::class, PriceHistoryPolicy::class);
        Gate::policy(ChartOfAccount::class, ChartOfAccountPolicy::class);
        Gate::policy(AccountMapping::class, AccountMappingPolicy::class);
        Gate::policy(AccountingPeriod::class, AccountingPeriodPolicy::class);
        Gate::policy(JournalEntry::class, JournalEntryPolicy::class);
        Gate::policy(Customer::class, CustomerPolicy::class);
        Gate::policy(Supplier::class, SupplierPolicy::class);
        Gate::policy(PaymentMethod::class, PaymentMethodPolicy::class);
        Gate::policy(Payment::class, PaymentPolicy::class);
        Gate::policy(InternalTransfer::class, InternalTransferPolicy::class);
        Gate::policy(Warehouse::class, WarehousePolicy::class);
        Gate::policy(PurchaseInvoice::class, PurchaseInvoicePolicy::class);
        Gate::policy(PurchaseOrder::class, PurchaseOrderPolicy::class);
        Gate::policy(PurchaseReceipt::class, PurchaseReceiptPolicy::class);
        Gate::policy(PurchaseReturn::class, PurchaseReturnPolicy::class);
        Gate::policy(SupplierRma::class, SupplierRmaPolicy::class);
        Gate::policy(SalesPricingService::class, SalesPricingPolicy::class);
        Gate::policy(SalesInvoice::class, SalesInvoicePolicy::class);
        Gate::policy(Quotation::class, QuotationPolicy::class);
        Gate::policy(SalesOrder::class, SalesOrderPolicy::class);
        Gate::policy(SalesReturn::class, SalesReturnPolicy::class);
        Gate::policy(Warranty::class, WarrantyPolicy::class);

        // The F5.6 payment engine allocates
        // supplier payments against posted
        // purchase invoices (F7.4).
        app(RegisterPurchaseInvoiceAllocatable::class)->register();

        // The F5.6 payment engine allocates
        // customer receipts against posted
        // sales invoices (F8.2).
        app(RegisterSalesInvoiceAllocatable::class)->register();

        // Linked-records resolvers (F5.10): one per record type.
        // New types (invoice, stock, cheque, attachment) register
        // when F6/F7/F8 build them.
        LinkedRecordsRegistry::register('payment', PaymentLinkedRecords::resolve(...));
        LinkedRecordsRegistry::register('internal_transfer', InternalTransferLinkedRecords::resolve(...));
        LinkedRecordsRegistry::register('cash_account_movement', CashAccountMovementLinkedRecords::resolve(...));
        LinkedRecordsRegistry::register('journal_entry', JournalEntryLinkedRecords::resolve(...));
        LinkedRecordsRegistry::register('cash_account', CashAccountLinkedRecords::resolve(...));
        LinkedRecordsRegistry::register('customer', fn (Business $business, User $user, int|string $id): ?array => PartyLinkedRecords::resolveFor($business, $user, 'customer', $id));
        LinkedRecordsRegistry::register('supplier', fn (Business $business, User $user, int|string $id): ?array => PartyLinkedRecords::resolveFor($business, $user, 'supplier', $id));
        LinkedRecordsRegistry::register('cash_reconciliation', CashReconciliationLinkedRecords::resolve(...));
        LinkedRecordsRegistry::register('sales_invoice', SalesInvoiceLinkedRecords::resolve(...));
    }
}
