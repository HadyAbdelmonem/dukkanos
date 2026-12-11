<script setup lang="ts">
import { router, usePage } from "@inertiajs/vue3";
import { computed, ref, watch } from "vue";
import { ChevronDown, Globe, LogOut, Menu } from "lucide-vue-next";
import Toast from "../components/ui/Toast.vue";
import ConnectivityBanner from "../Components/ConnectivityBanner.vue";
import { useToast } from "../composables/useToast";

// Application shell layout (F1.4). Sidebar navigation on the side
// (right in RTL) with grouped, collapsible sections; the header keeps
// only the menu toggle (mobile), the current business name and the
// locale switcher. All spacing/direction uses Tailwind logical
// properties (ms-/me-/ps-/pe-) so the layout mirrors in RTL.
// F2.1: the header shows auth state (login link for guests; profile /
// sessions / logout for users) and turns server flash messages into toasts.
interface AuthUser {
    id: number;
    name: string;
    email: string;
}

const page = usePage<{
    locale: string;
    dir: string;
    auth: { user: AuthUser | null };
    flash: { success?: string | null; error?: string | null };
    sandboxBusiness: boolean;
    permissions?: string[];
    business?: { id: number; name: string } | null;
}>();

const locale = computed(() => page.props.locale ?? "ar");
const otherLocale = computed(() => (locale.value === "ar" ? "en" : "ar"));
const user = computed(() => page.props.auth?.user ?? null);
const sandboxBusiness = computed(() => page.props.sandboxBusiness ?? false);

const { show } = useToast();

watch(
    () => page.props.flash,
    (flash) => {
        if (flash?.success) show(flash.success, "success");
        if (flash?.error) show(flash.error, "error");
    },
    { immediate: true },
);

function switchLocale(): void {
    // The locale lives in the session, but the frontend translations
    // (laravel-vue-i18n) read the active language from <html lang>
    // ONCE, when the app mounts — an Inertia page swap never reloads
    // them, so switching locale through Inertia alone changes the
    // session and re-renders the same Arabic strings. The document
    // must reload for the new language to take effect.
    router.post(
        `/locale/${otherLocale.value}`,
        {},
        {
            preserveScroll: true,
            onSuccess: () => window.location.reload(),
        },
    );
}

function logout(): void {
    router.post("/logout");
}

// Sidebar navigation: the menus live on the side, grouped and
// collapsible, instead of one long row across the top (which overflowed
// on narrow screens). On mobile the sidebar is hidden behind the menu
// toggle; from md up it is always visible.
const sidebarOpen = ref(false);

// The page URL is read defensively: the unit test mounts this layout
// with a minimal usePage mock, and a missing url must not crash it.
const currentUrl = computed(() => page.url ?? "");

const businessId = computed<number | null>(() => {
    const match = currentUrl.value.match(/^\/businesses\/(\d+)/);
    return match ? Number(match[1]) : null;
});
const businessName = computed(() => page.props.business?.name ?? null);

interface NavItem {
    href: string;
    label: string;
    permission?: string;
}

interface NavGroup {
    title: string;
    items: NavItem[];
}

// ERP-ordered sidebar (Phase A): every href below is a verified static
// GET route under /businesses/{id}. Pages that only exist per parent
// record (warehouse balances/movements, cash sessions/reconciliations,
// bank statements) have no static route and are intentionally omitted.
// Each link carries the permission its page requires on the backend;
// links the current role does not allow are hidden (and empty groups
// with them), so every user sees only what their role allows. The
// owner/manager hold every permission and see all links.
const allBusinessGroups = computed<NavGroup[]>(() => {
    const id = businessId.value;
    if (id === null) {
        return [];
    }
    const item = (path: string, label: string, permission: string): NavItem => ({
        href: `/businesses/${id}/${path}`,
        label,
        permission,
    });

    return [
        {
            title: "dashboard.title",
            items: [
                item("dashboard", "dashboard.title", "dashboard.view"),
                item("alerts", "alerts.center_title", "alerts.view"),
                item("digests", "digest.title", "digest.view"),
            ],
        },
        {
            title: "sales.title",
            items: [
                item("sales/pos", "sales.pos", "sales.manage"),
                item("sales/invoices/create", "sales.create", "sales.manage"),
                item("sales/invoices", "sales.invoices", "sales.view"),
                item("sales/quotations", "sales.quotations", "sales.view"),
                item("sales/orders", "sales.orders", "sales.view"),
                item("sales/returns", "business.nav_sales_returns", "sales.view"),
                item("sales/warranties", "warranty.warranties", "sales.view_warranty"),
                item("collections", "collections.title", "collections.view"),
                item("installments", "installments.title", "installments.manage"),
            ],
        },
        {
            title: "business.nav_purchasing",
            items: [
                item("purchasing/invoices/create", "purchasing.create", "purchase.manage"),
                item("purchasing/invoices", "purchasing.invoices", "purchase.view"),
                item("purchasing/orders", "purchasing.orders", "purchase.view"),
                item("purchasing/receipts", "purchasing.receipts", "purchase.view"),
                item("purchasing/returns", "purchasing.returns", "purchase.view"),
                item("purchasing/rmas", "purchasing.rma", "purchase.view"),
                item("purchasing/price-comparison", "purchasing.price_comparison", "purchase.view"),
                item("purchasing/suggested", "purchasing.suggested_purchases", "purchase.view"),
                item("landed-cost", "landed_cost.title", "landed_cost.manage"),
                item("consignment", "consignment.title", "consignment.manage"),
            ],
        },
        {
            title: "business.nav_inventory",
            items: [
                item("warehouses", "warehouses.title", "warehouse.view"),
                item("inventory/transfers", "stock.transfers", "stock.manage"),
                item("inventory/adjustments", "stock.adjustments", "stock.manage"),
                item("inventory/counts", "stock.counts", "stock.manage"),
                item("inventory/reservations", "stock.reservations", "stock.manage"),
                item("inventory/opening-stock/create", "stock.opening_stock", "stock.manage"),
                item("inventory/costs/create", "stock.cost_adjustment", "stock.manage"),
                item("inventory/reconciliation", "stock.reconciliation", "stock.manage"),
                item("inventory/reports", "stock.reports", "stock.view"),
            ],
        },
        {
            title: "catalog.catalog",
            items: [
                item("products", "catalog.products", "catalog.view"),
                item("categories", "catalog.categories", "catalog.view"),
                item("brands", "catalog.brands", "catalog.view"),
                item("units", "units.title", "catalog.view"),
                item("price-lists", "pricing.title", "price_list.manage"),
                item("bulk-prices", "pricing.bulk_title", "price.bulk_update"),
                item("catalog/imports", "catalog.import", "catalog.import"),
                item("catalog/cable-rolls", "catalog.cable_rolls", "catalog.cable_manage"),
                item("catalog/labels", "catalog.label_templates", "catalog.print_labels"),
                item("catalog/scale-barcodes", "catalog.scale_barcodes", "catalog.scale_manage"),
                item("catalog/tax", "catalog.tax_rates", "tax.manage"),
                item("search", "search.title", "catalog.view"),
            ],
        },
        {
            title: "business.nav_parties",
            items: [
                item("parties/customers", "parties.customers", "parties.manage"),
                item("parties/suppliers", "parties.suppliers", "parties.manage"),
                item("parties/customer/aging", "business.nav_customer_aging", "parties.manage"),
                item("parties/supplier/aging", "business.nav_supplier_aging", "parties.manage"),
            ],
        },
        {
            title: "business.nav_finance_treasury",
            items: [
                item("cash-accounts", "cash_accounts.title", "cash_account.view"),
                item("cash/search", "cash_account_movements.title", "cash_account.view_ledger"),
                item("expenses", "expenses.title", "expenses.view"),
                item("recurring-expenses", "expenses.recurring", "expenses.view"),
                item("cheques", "cheques.title", "cheques.view"),
                item("internal-transfers", "internal_transfers.title", "cash_account.view"),
                item("custody", "custody.title", "custody.view"),
                item("owner-transactions", "owner_transactions.title", "owner_transactions.view"),
                item("payment-methods", "payment_methods.title", "payment_method.edit_settings"),
                item("payments", "payments.title", "cash_account.view"),
                item("day-closes", "day_close.title", "day_close.view"),
                item("exchange-rates", "fx.title", "fx.manage"),
                item("fx-revaluations", "fx.revaluations_title", "fx.manage"),
            ],
        },
        {
            title: "business.nav_accounting",
            items: [
                item("accounting/chart", "accounting.chart_of_accounts", "accounting.manage"),
                item("accounting/journals", "accounting.journal_list", "accounting.manage"),
                item(
                    "accounting/journals/create",
                    "accounting.journal_create",
                    "accounting.manage",
                ),
                item(
                    "accounting/opening-balances",
                    "accounting.opening_balances",
                    "accounting.manage",
                ),
                item("accounting/fixed-assets", "fixed_assets.title", "fixed_assets.view"),
                item("accounting/periods", "accounting.accounting_periods", "accounting.manage"),
                item("accounting/reconciliation", "reconciliation.page_title", "accounting.manage"),
                item("accounting/mappings", "accounting.account_mappings", "accounting.manage"),
                item("accounting/posting-matrix", "accounting.posting_matrix", "accounting.manage"),
            ],
        },
        {
            title: "business.nav_tax",
            items: [
                item("vat-returns", "vat_returns.title", "tax.manage"),
                item("withholding-deductions", "business.nav_withholding_deductions", "tax.manage"),
                item("withholding-rules", "business.nav_withholding_rules", "tax.manage"),
                item("stamp-duty-assessments", "business.nav_stamp_duty_assessments", "tax.manage"),
                item("stamp-duty-rules", "business.nav_stamp_duty_rules", "tax.manage"),
                item("einvoice-submissions", "einvoice.title", "tax.manage"),
                item("einvoice-connection", "einvoice.connection", "tax.manage"),
                item("tax-reports", "tax_reports.title", "tax.manage"),
            ],
        },
        {
            title: "business.nav_reports",
            items: [
                item("reports", "reports.library_title", "reports.view"),
                item("collections/reports", "collections.reports", "collections.view"),
            ],
        },
        {
            title: "projects.title",
            items: [item("projects", "projects.title", "projects.manage")],
        },
        {
            title: "business.settings",
            items: [
                item("setup", "onboarding.setup_title", "business.settings.view"),
                item("settings/edit", "business.edit_settings", "business.settings.view"),
                item("", "business.branches", "business.view"),
                item("mobile", "mobile.title", "dashboard.view"),
                item("members", "members.members", "members.view"),
                item("roles", "roles.roles", "roles.view"),
                item("approval-rules", "approval.title", "business.settings.view"),
                item("audit", "audit.title", "audit.view"),
                item("privacy", "privacy.title", "business.view"),
                item("attachments", "attachments.title", "attachments.view"),
                item("support", "support.title", "support.report"),
                item("data-quality", "data_quality.title", "parties.manage"),
                item("backups", "backups.title", "backup.view"),
                item("alerts/rules", "alerts.rules_title", "alerts.manage"),
            ],
        },
    ];
});

// Permission gating: shared props carry the user's permission names
// for the current business. Undefined (non-business pages / unit
// tests) keeps every link; an array filters strictly.
const businessGroups = computed<NavGroup[]>(() => {
    const permissions = page.props.permissions;
    if (permissions === undefined) {
        return allBusinessGroups.value;
    }
    const allowed = new Set(permissions);
    return allBusinessGroups.value
        .map((group) => ({
            ...group,
            items: group.items.filter(
                (item) => item.permission === undefined || allowed.has(item.permission),
            ),
        }))
        .filter((group) => group.items.length > 0);
});

const generalItems: NavItem[] = [
    { href: "/", label: "app.nav.home" },
    { href: "/businesses", label: "business.businesses" },
    { href: "/invites", label: "members.invites" },
    { href: "/help/manual", label: "onboarding.help_link" },
];

const accountItems: NavItem[] = [
    { href: "/sessions", label: "auth.sessions" },
    { href: "/two-factor", label: "two_factor.manage_title" },
];

// Active link: longest matching href wins, so e.g. /sales/invoices/create
// highlights "new invoice" (not the invoices list), /collections/reports
// highlights collection reports (not collections), and /alerts/rules
// highlights alert rules (not the alert center).
const activeBusinessHref = computed<string | null>(() => {
    const url = currentUrl.value.split("?")[0];
    let best: string | null = null;
    for (const group of businessGroups.value) {
        for (const item of group.items) {
            if (url === item.href || url.startsWith(`${item.href}/`)) {
                if (best === null || item.href.length > best.length) {
                    best = item.href;
                }
            }
        }
    }
    return best;
});

const activeGroupTitle = computed<string | null>(() => {
    if (activeBusinessHref.value === null) {
        return null;
    }
    return (
        businessGroups.value.find((group) =>
            group.items.some((item) => item.href === activeBusinessHref.value),
        )?.title ?? null
    );
});

// Collapsible groups. Open state is in-memory only (E1.9: no browser
// storage APIs anywhere in the frontend); by default the dashboard and
// sales groups are open, plus whichever group contains the current page
// (forced open on navigation, still foldable afterwards).
const DEFAULT_OPEN_GROUPS = ["dashboard.title", "sales.title"];

const openGroups = ref<Record<string, boolean>>({});

watch(
    activeGroupTitle,
    (title) => {
        if (title !== null) {
            openGroups.value[title] = true;
        }
    },
    { immediate: true },
);

function isGroupOpen(key: string): boolean {
    return openGroups.value[key] ?? DEFAULT_OPEN_GROUPS.includes(key);
}

function toggleGroup(key: string): void {
    openGroups.value[key] = !isGroupOpen(key);
}

function isActive(href: string, exact = false): boolean {
    const url = currentUrl.value.split("?")[0];
    if (href === "/") {
        return url === "/";
    }
    if (exact) {
        return url === href;
    }
    // Business links use longest-match; other links keep prefix matching.
    if (businessId.value !== null && href.startsWith(`/businesses/${businessId.value}/`)) {
        return href === activeBusinessHref.value;
    }
    return url === href || url.startsWith(`${href}/`);
}
</script>

<template>
    <div class="flex min-h-screen flex-col bg-canvas text-ink md:flex-row">
        <aside
            :class="sidebarOpen ? 'flex' : 'hidden'"
            class="max-h-[85vh] w-full shrink-0 flex-col overflow-y-auto border-b border-white/10 bg-ink text-slate-200 md:sticky md:top-0 md:flex md:h-screen md:max-h-none md:w-64 md:self-start md:border-e md:border-b-0 md:border-white/10"
        >
            <div class="flex items-center justify-between px-4 py-3">
                <a href="/" class="text-lg font-bold tracking-tight text-white" @click="sidebarOpen = false">
                    {{ $t("app.name") }}
                </a>
                <button
                    type="button"
                    class="rounded-lg border border-white/25 px-2 py-1 text-sm font-medium text-slate-200 hover:bg-white/10 md:hidden"
                    :aria-label="$t('app.actions.close')"
                    @click="sidebarOpen = false"
                >
                    ✕
                </button>
            </div>

            <nav class="flex flex-col gap-5 px-3 pb-4">
                <div v-if="businessId !== null">
                    <a
                        :href="`/businesses/${businessId}`"
                        class="block rounded-xl px-3 py-2 text-base font-bold text-white hover:bg-white/10"
                        :class="isActive(`/businesses/${businessId}`, true) ? 'bg-white/15' : ''"
                        @click="sidebarOpen = false"
                    >
                        {{ businessName ?? $t("business.businesses") }}
                    </a>
                    <div v-for="group in businessGroups" :key="group.title" class="mt-2">
                        <button
                            type="button"
                            class="flex w-full items-center justify-between rounded-xl px-3 py-2 text-sm font-bold text-slate-100 hover:bg-white/10"
                            :aria-expanded="isGroupOpen(group.title)"
                            @click="toggleGroup(group.title)"
                        >
                            {{ $t(group.title) }}
                            <ChevronDown
                                class="h-4 w-4 shrink-0 text-brand-200 transition-transform"
                                :class="isGroupOpen(group.title) ? '' : 'rotate-90'"
                            />
                        </button>
                        <div v-show="isGroupOpen(group.title)" class="mt-1 flex flex-col">
                            <a
                                v-for="item in group.items"
                                :key="item.href"
                                :href="item.href"
                                class="rounded-lg px-3 py-1.5 text-sm text-slate-300 hover:bg-white/10"
                                :class="isActive(item.href) ? 'bg-brand-600/25 font-semibold text-white' : ''"
                                :aria-current="isActive(item.href) ? 'page' : undefined"
                                @click="sidebarOpen = false"
                            >
                                {{ $t(item.label) }}
                            </a>
                        </div>
                    </div>
                </div>

                <div>
                    <p class="px-3 text-xs font-bold tracking-wide text-brand-200/80 uppercase">
                        {{ $t("app.nav.general") }}
                    </p>
                    <div class="mt-1 flex flex-col">
                        <template v-for="item in generalItems" :key="item.href">
                            <a
                                v-if="item.href === '/' || item.href === '/help/manual' || user"
                                :href="item.href"
                                class="rounded-lg px-3 py-1.5 text-sm text-slate-300 hover:bg-white/10"
                                :class="
                                    isActive(item.href, true) ? 'bg-brand-600/25 font-semibold text-white' : ''
                                "
                                @click="sidebarOpen = false"
                            >
                                {{ $t(item.label) }}
                            </a>
                        </template>
                    </div>
                </div>

                <div v-if="user">
                    <p class="px-3 text-xs font-bold tracking-wide text-brand-200/80 uppercase">
                        {{ $t("app.nav.account") }}
                    </p>
                    <div class="mt-1 flex flex-col">
                        <a
                            href="/profile"
                            class="rounded-lg px-3 py-1.5 text-sm text-slate-300 hover:bg-white/10"
                            :class="isActive('/profile', true) ? 'bg-brand-600/25 font-semibold text-white' : ''"
                            @click="sidebarOpen = false"
                        >
                            {{ user.name }}
                        </a>
                        <a
                            v-for="item in accountItems"
                            :key="item.href"
                            :href="item.href"
                            class="rounded-lg px-3 py-1.5 text-sm text-slate-300 hover:bg-white/10"
                            :class="isActive(item.href, true) ? 'bg-brand-600/25 font-semibold text-white' : ''"
                            @click="sidebarOpen = false"
                        >
                            {{ $t(item.label) }}
                        </a>
                        <button
                            type="button"
                            class="mt-1 inline-flex items-center gap-1.5 rounded-lg border border-white/25 px-3 py-1.5 text-start text-sm font-medium text-slate-200 hover:bg-white/10"
                            @click="logout"
                        >
                            <LogOut class="h-4 w-4" />
                            {{ $t("auth.logout") }}
                        </button>
                    </div>
                </div>

                <a
                    v-else
                    href="/login"
                    class="rounded-lg px-3 py-1.5 text-sm font-medium text-slate-200 hover:bg-white/10"
                    @click="sidebarOpen = false"
                >
                    {{ $t("auth.login") }}
                </a>
            </nav>
        </aside>

        <div class="flex min-w-0 flex-1 flex-col">
            <ConnectivityBanner />
            <div
                v-if="sandboxBusiness"
                class="bg-amber-500 px-4 py-2 text-center text-sm font-semibold text-white"
                role="alert"
            >
                {{ $t("onboarding.sandbox_banner") }}
            </div>

            <header class="sticky top-0 z-20 border-b border-line bg-white/90 backdrop-blur">
                <div class="flex items-center justify-between gap-4 px-4 py-3">
                    <div class="flex items-center gap-2">
                        <button
                            type="button"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-line-strong px-3 py-1.5 text-sm font-medium text-ink-soft hover:bg-surface-alt md:hidden"
                            :aria-label="$t('app.nav.menu')"
                            @click="sidebarOpen = !sidebarOpen"
                        >
                            <Menu class="h-4 w-4" />
                            {{ $t("app.nav.menu") }}
                        </button>
                        <span class="text-sm font-medium text-ink-soft">
                            {{ businessName ?? $t("app.name") }}
                        </span>
                    </div>
                    <button
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-lg border border-line-strong px-3 py-1.5 text-sm font-medium text-ink-soft hover:bg-surface-alt"
                        :aria-label="$t('app.actions.language')"
                        @click="switchLocale"
                    >
                        <Globe class="h-4 w-4" />
                        {{
                            otherLocale === "ar"
                                ? $t("app.actions.switch_to_arabic")
                                : $t("app.actions.switch_to_english")
                        }}
                    </button>
                </div>
            </header>

            <main class="mx-auto w-full max-w-5xl flex-1 px-3 py-5 sm:px-4 sm:py-8">
                <slot />
            </main>

            <footer class="border-t border-line/70">
                <p class="mx-auto max-w-5xl px-4 py-4 text-center text-sm text-ink-soft/80">
                    {{ $t("app.footer.tagline") }}
                </p>
            </footer>

            <Toast />
        </div>
    </div>
</template>
