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
use App\Modules\Business\Services\BackupDestination;
use App\Modules\Business\Services\DriveClient;
use App\Modules\Business\Services\GoogleDriveHttpClient;
use App\Modules\Business\Services\LocalBackupDestination;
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
use App\Modules\Consignment\Models\ConsignmentReceipt;
use App\Modules\Consignment\Models\ConsignmentReturn;
use App\Modules\Consignment\Policies\ConsignmentPolicy;
use App\Modules\Fx\Models\ExchangeRate;
use App\Modules\Fx\Models\FxRevaluation;
use App\Modules\Fx\Policies\ExchangeRatePolicy;
use App\Modules\Fx\Policies\FxRevaluationPolicy;
use App\Modules\Identity\Models\User;
use App\Modules\Installments\Models\InstallmentPlan;
use App\Modules\Installments\Policies\InstallmentPlanPolicy;
use App\Modules\Installments\Services\RegisterInstallmentAllocatable;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Policies\WarehousePolicy;
use App\Modules\LandedCost\Models\LandedCostDocument;
use App\Modules\LandedCost\Policies\LandedCostDocumentPolicy;
use App\Modules\LandedCost\Services\RegisterLandedCostAllocatable;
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
use App\Modules\Platform\Policies\PlatformPolicy;
use App\Modules\Projects\Models\Project;
use App\Modules\Projects\Policies\ProjectPolicy;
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
use App\Modules\Tax\Services\DocumentSigner;
use App\Modules\Tax\Services\FakeEinvoiceGateway;
use App\Modules\Tax\Services\NullDocumentSigner;
use App\Shared\LinkedRecords\LinkedRecordsRegistry;
use App\Shared\LinkedRecords\Resolvers\CashAccountLinkedRecords;
use App\Shared\LinkedRecords\Resolvers\CashAccountMovementLinkedRecords;
use App\Shared\LinkedRecords\Resolvers\CashReconciliationLinkedRecords;
use App\Shared\LinkedRecords\Resolvers\InternalTransferLinkedRecords;
use App\Shared\LinkedRecords\Resolvers\JournalEntryLinkedRecords;
use App\Shared\LinkedRecords\Resolvers\PartyLinkedRecords;
use App\Shared\LinkedRecords\Resolvers\PaymentLinkedRecords;
use App\Shared\LinkedRecords\Resolvers\SalesInvoiceLinkedRecords;
use App\Shared\Mail\ApiMailTransport;
use App\Shared\Money\MoneyFormatter;
use App\Shared\Observability\SlowQueryRecorder;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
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

        // Backup destination (F12.11): the local driver is the
        // configured destination until the R2/B2 provider choice is
        // made (Phase 0 gate: choice open) — the object-storage
        // driver plugs into the BackupDestination contract here.
        $this->app->bind(BackupDestination::class, LocalBackupDestination::class);

        // Drive client (F12.12): the real HTTP client. It is built
        // with the business's connection, so callers resolve it
        // with app(DriveClient::class, ['connection' => $conn]).
        // The Drive gate (DriveDestinationGate) decides whether it
        // is ever used — the binding alone enables nothing.
        $this->app->bind(DriveClient::class, GoogleDriveHttpClient::class);

        // E-invoice signer (F13.4): the null signer until the
        // HSM/CAdES signer exists (Phase 16). A document signed
        // by it carries no signature and may only go to the ETA
        // preprod sandbox — production is refused.
        $this->app->bind(DocumentSigner::class, NullDocumentSigner::class);

        // E-invoice fake gateway (F13.4): one instance per
        // process, so tests can inspect its recorded calls.
        $this->app->singleton(FakeEinvoiceGateway::class);

        // Slow-query recorder (F12.13): one counter for the whole
        // request/process, read by the benchmark commands.
        $this->app->singleton(SlowQueryRecorder::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Absolute URLs follow APP_URL, not whatever host the request came
        // through. Behind the host's proxy the request host is the
        // alwaysdata name, which made in-page links to journals, payments
        // and linked records leave the site and lose the session.
        if (is_string(config('app.url')) && config('app.url') !== '') {
            \Illuminate\Support\Facades\URL::forceRootUrl(config('app.url'));
        }

        // Non-numeric ids are a 404, never a 500: every id-like route
        // parameter (enumerated from route:list; the controllers type
        // them int / model) only matches digits, so /businesses/abc
        // fails routing instead of throwing a TypeError in the
        // controller. Slug/string parameters stay unconstrained:
        // locale, token, type, documentType, partyType, decision,
        // batch, path, id (linked-records / devtools). Five names are
        // overloaded — numeric in one place, a string in another —
        // so they are constrained per-route instead of globally:
        // period (VAT period string), report (report slug), role
        // (account-mapping role), rule (alert rule key), session
        // (auth session id).
        foreach ([
            'account', 'adjustment', 'advance', 'alert', 'alias',
            'assessment', 'asset', 'attachment', 'attribute', 'auditLog',
            'branch', 'brand', 'business', 'category', 'cheque', 'claim',
            'close', 'count', 'custody', 'customer', 'deduction',
            'delivery', 'document', 'documentId', 'duplicate', 'employee',
            'entry', 'expense', 'export', 'handover', 'import',
            'installment', 'invitation', 'invoice', 'leave', 'line', 'member', 'method',
            'movement', 'order', 'party', 'payment', 'payslip', 'point',
            'priceList', 'product', 'productPrice', 'productUnit',
            'project', 'promise', 'purchaseReturn', 'quotation', 'rate',
            'receipt', 'recipient', 'reconciliation', 'record',
            'recurring', 'relationship', 'reminder', 'reservation',
            'return', 'revaluation', 'rma', 'roll', 'row', 'salesReturn',
            'size', 'statement', 'submission', 'supplier', 'supplierCode',
            'supplierPrice', 'template', 'transaction', 'transfer', 'unit',
            'user', 'variant', 'warehouse', 'warranty',
        ] as $parameter) {
            Route::pattern($parameter, '[0-9]+');
        }

        // One money format in Blade print/receipt views (fix-v2
        // item 5): @money($amount, $currency) prints two decimals.
        Blade::directive('money', fn (string $expression): string => '<?php echo e('.MoneyFormatter::class."::format({$expression})); ?>");

        // Auth-surface rate limits (F12.9). Login and the 2FA challenge
        // already throttle INSIDE their actions (LoginAction and
        // VerifyTwoFactorChallengeAction: 5 attempts / 60s per email+IP,
        // with a localized lockout message and an audit row) — a
        // middleware limiter there would 429 before the action runs and
        // break those flows. The middleware limiter covers only the two
        // routes with no application-level throttle: the 2FA enrollment
        // confirm and the password-reset posts. Each limiter is keyed by
        // IP + the target identity, so one attacker's attempts never
        // lock out a different user from the same IP.
        RateLimiter::for('two-factor-confirm', fn (Request $request): Limit => Limit::perMinute(5)->by(
            $request->ip().'|'.(string) $request->user()?->getKey(),
        ));
        RateLimiter::for('password-reset', fn (Request $request): Limit => Limit::perMinute(5)->by(
            $request->ip().'|'.(string) $request->input('email', ''),
        ));
        // Invitation acceptance (Phase 19): token guessing is
        // throttled per IP; the token itself is 64 random chars
        // and only its hash is stored.
        RateLimiter::for('invitation-accept', fn (Request $request): Limit => Limit::perMinute(10)->by(
            $request->ip(),
        ));

        // HTTPS-API mail transport (Phase 19, F19.4, P19-ADR-02):
        // MAIL_MAILER=dukkan-api sends through Resend/Postmark
        // over HTTPS because Render free blocks outbound SMTP.
        // Invitations, resends and password resets share it.
        Mail::extend('dukkan-api', fn (): ApiMailTransport => new ApiMailTransport(
            provider: (string) config('services.mail_api.provider', 'resend'),
            apiKey: is_string(config('services.mail_api.key'))
                ? config('services.mail_api.key')
                : null,
            endpoint: is_string(config('services.mail_api.endpoint'))
                ? config('services.mail_api.endpoint')
                : null,
            timeout: (int) config('services.mail_api.timeout', 15),
        ));

        // Slow-query review (F12.13, E12.24). Every query at or
        // over the configured threshold is logged as a structured
        // warning and counted. The binding VALUES are never logged
        // (they can carry personal data) — only the SQL with
        // placeholders, the duration and the binding count.
        DB::listen(function (QueryExecuted $query): void {
            $threshold = (float) config('performance.slow_query_ms', 500);

            if ($query->time < $threshold) {
                return;
            }

            app(SlowQueryRecorder::class)->record($query->time);

            Log::warning('slow_query', [
                'sql' => $query->sql,
                'duration_ms' => $query->time,
                'bindings' => count($query->bindings),
                'connection' => $query->connectionName,
            ]);
        });

        // Password-reset link carries the shop (Phase 18, F18.4):
        // when the reset was requested at a shop address, the
        // emailed link points back under /s/<slug>/ so the user
        // returns to that shop's sign-in. The slug is validated
        // again by ResolveShopSlug when the link is opened.
        ResetPassword::createUrlUsing(function ($user, string $token): string {
            $slug = session('password_reset_shop_slug');
            $path = is_string($slug) && $slug !== ''
                ? '/s/'.$slug.'/reset-password/'.$token
                : '/reset-password/'.$token;

            return url($path.'?email='.urlencode((string) $user->getEmailForPasswordReset()));
        });

        // Platform authority (Phase 17, F17.1, P17-ADR-01): one
        // `platform` gate backed by PlatformPolicy. The flag behind
        // it (`users.is_platform_owner`) is seeder-only.
        Gate::define('platform', [PlatformPolicy::class, 'viewConsole']);
        Gate::define('platform.viewShops', [PlatformPolicy::class, 'viewShops']);
        Gate::define('platform.createShop', [PlatformPolicy::class, 'createShop']);
        Gate::define('platform.suspendShop', [PlatformPolicy::class, 'suspendShop']);
        Gate::define('platform.activateShop', [PlatformPolicy::class, 'activateShop']);
        Gate::define('platform.renameShop', [PlatformPolicy::class, 'renameShop']);
        Gate::define('platform.viewUsers', [PlatformPolicy::class, 'viewUsers']);
        Gate::define('platform.viewActivity', [PlatformPolicy::class, 'viewActivity']);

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
        Gate::policy(ExchangeRate::class, ExchangeRatePolicy::class);
        Gate::policy(FxRevaluation::class, FxRevaluationPolicy::class);
        Gate::policy(LandedCostDocument::class, LandedCostDocumentPolicy::class);
        Gate::policy(InstallmentPlan::class, InstallmentPlanPolicy::class);
        Gate::policy(Project::class, ProjectPolicy::class);
        Gate::policy(ConsignmentReceipt::class, ConsignmentPolicy::class);
        Gate::policy(ConsignmentReturn::class, ConsignmentPolicy::class);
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

        // The F5.6 payment engine allocates
        // supplier payments against posted
        // landed-cost documents (F14.5).
        app(RegisterLandedCostAllocatable::class)->register();

        // The F5.6 payment engine allocates
        // customer receipts against open
        // installment rows (F15.1).
        app(RegisterInstallmentAllocatable::class)->register();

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
