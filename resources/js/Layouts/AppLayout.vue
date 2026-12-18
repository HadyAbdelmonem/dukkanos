<script setup lang="ts">
import { router, usePage } from "@inertiajs/vue3";
import TrialBanner from "../Components/TrialBanner.vue";
import { computed, nextTick, onBeforeUnmount, ref, watch, type Component } from "vue";
import {
    ArrowLeftRight,
    ArrowRightLeft,
    BadgeDollarSign,
    Banknote,
    BarChart3,
    Barcode,
    BellPlus,
    BellRing,
    Bookmark,
    BookOpen,
    Briefcase,
    Building2,
    Cable,
    CalendarDays,
    CalendarClock,
    CalendarRange,
    CheckCheck,
    ChevronDown,
    Clock,
    CircleDollarSign,
    CircleHelp,
    ClipboardCheck,
    ClipboardList,
    Container,
    CreditCard,
    DatabaseBackup,
    FileCheck2,
    FilePlus2,
    FileText,
    FolderKanban,
    FolderTree,
    GitCompare,
    Globe,
    Grid3x3,
    HandCoins,
    Handshake,
    History,
    Home,
    Hourglass,
    IdCard,
    KeyRound,
    Landmark,
    Layers,
    LayoutDashboard,
    LifeBuoy,
    Lightbulb,
    Link2,
    ListChecks,
    Lock,
    Mail,
    Menu,
    MinusCircle,
    MonitorSmartphone,
    Network,
    Newspaper,
    Package,
    PackageCheck,
    PackageOpen,
    PackagePlus,
    PanelLeftClose,
    PanelLeftOpen,
    Paperclip,
    PenLine,
    Percent,
    PieChart,
    Plug,
    Printer,
    Receipt,
    ReceiptText,
    Repeat,
    Rocket,
    RotateCcw,
    Ruler,
    Scale,
    ScrollText,
    Search,
    Settings,
    Shield,
    ShieldCheck,
    ShoppingCart,
    SlidersHorizontal,
    Smartphone,
    Stamp,
    Store,
    Tag,
    Tags,
    TrendingUp,
    Truck,
    Undo2,
    Upload,
    UserPlus,
    Users,
    Wallet,
    Warehouse,
    X,
} from "lucide-vue-next";
import Toast from "../components/ui/Toast.vue";
import ConnectivityBanner from "../Components/ConnectivityBanner.vue";
import ThemeToggle from "../Components/ThemeToggle.vue";
import { useToast } from "../composables/useToast";

// Application shell layout (F1.4). Sidebar navigation on the side
// (right in RTL) with grouped, collapsible sections; the header keeps
// the menu toggle (mobile), the current business and the account
// controls (theme, locale, sign out). All spacing/direction uses
// Tailwind logical properties (ms-/me-/ps-/pe-/start-/end-) so the
// layout mirrors in RTL.
//
// Visual redesign (Dec 2026): fixed navy rail, quiet dense type, glass
// header, one accent colour marking the current page. Every menu entry
// carries an icon from one set (lucide), so the rail can fold down to
// icons on a desk screen while a phone keeps plain words. The theme
// comes from the token layer in resources/css/app.css.
interface AuthUser {
    id: number;
    name: string;
    email: string;
}

const page = usePage<{
    locale: string;
    dir: string;
    auth: { user: AuthUser | null };
    flash: { success?: string | null; error?: string | null; warning?: string | null };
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
        // A warning is a save that went through with a caveat (a locked day):
        // keep it on screen longer than a plain confirmation.
        if (flash?.warning) show(flash.warning, "info", 9000);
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

// Sidebar navigation: the menus live on the side, grouped and
// collapsible, instead of one long row across the top (which overflowed
// on narrow screens). On mobile the sidebar is a slide-over behind the
// menu toggle; from md up it is always visible.
const sidebarOpen = ref(false);
const sidebarEl = ref<HTMLElement | null>(null);
const menuButtonEl = ref<HTMLButtonElement | null>(null);

// The phone drawer is a modal dialog: Esc closes it, Tab stays
// inside it, and focus returns to the menu button on close.
function onDrawerKeydown(event: KeyboardEvent): void {
    if (!sidebarOpen.value || window.innerWidth >= 768) {
        return;
    }
    if (event.key === "Escape") {
        sidebarOpen.value = false;
        return;
    }
    if (event.key !== "Tab" || sidebarEl.value === null) {
        return;
    }
    const focusable = Array.from(
        sidebarEl.value.querySelectorAll<HTMLElement>(
            'a[href], button:not([disabled]), input, select, textarea, [tabindex]:not([tabindex="-1"])',
        ),
    ).filter((el) => el.getClientRects().length > 0);
    if (focusable.length === 0) {
        return;
    }
    const first = focusable[0];
    const last = focusable[focusable.length - 1];
    if (event.shiftKey && document.activeElement === first) {
        event.preventDefault();
        last.focus();
    } else if (!event.shiftKey && document.activeElement === last) {
        event.preventDefault();
        first.focus();
    }
}

watch(sidebarOpen, async (open) => {
    if (open) {
        document.addEventListener("keydown", onDrawerKeydown);
        await nextTick();
        sidebarEl.value?.querySelector<HTMLElement>("a[href], button:not([disabled])")?.focus();
    } else {
        document.removeEventListener("keydown", onDrawerKeydown);
        if (window.innerWidth < 768) {
            menuButtonEl.value?.focus();
        }
    }
});

onBeforeUnmount(() => document.removeEventListener("keydown", onDrawerKeydown));

// Desktop rail: icons + labels, or icons only. Remembered in a cookie
// so the choice survives navigation and reloads (same mechanism as the
// theme; nothing authoritative is stored, only the layout preference).
const SIDEBAR_COOKIE = "dukkanos_sidebar";

function readCollapsed(): boolean {
    if (typeof document === "undefined") {
        return false;
    }
    const match = document.cookie.split("; ").find((part) => part.startsWith(`${SIDEBAR_COOKIE}=`));
    return match?.slice(SIDEBAR_COOKIE.length + 1) === "collapsed";
}

const collapsed = ref(readCollapsed());

function toggleCollapsed(): void {
    collapsed.value = !collapsed.value;
    const secure = window.location.protocol === "https:" ? "; secure" : "";
    document.cookie = `${SIDEBAR_COOKIE}=${collapsed.value ? "collapsed" : "expanded"}; path=/; max-age=${60 * 60 * 24 * 365}; samesite=lax${secure}`;
}

// One icon set for the whole menu: every entry maps to a lucide glyph,
// and the map is keyed by the translation key so a renamed route keeps
// its icon. Unknown keys fall back to a neutral mark rather than an
// empty space.
const ICONS: Record<string, Component> = {
    "dashboard.title": LayoutDashboard,
    "alerts.center_title": BellRing,
    "digest.title": Newspaper,
    "sales.pos": Store,
    "sales.create": FilePlus2,
    "sales.invoices": ReceiptText,
    "sales.quotations": FileText,
    "sales.orders": ClipboardList,
    "business.nav_sales_returns": Undo2,
    "warranty.warranties": ShieldCheck,
    "collections.title": HandCoins,
    "installments.title": CalendarClock,
    "purchasing.create": ShoppingCart,
    "purchasing.invoices": PackageCheck,
    "purchasing.orders": ClipboardCheck,
    "purchasing.receipts": PackageOpen,
    "purchasing.returns": Undo2,
    "purchasing.rma": RotateCcw,
    "purchasing.price_comparison": Scale,
    "purchasing.suggested_purchases": Lightbulb,
    "landed_cost.title": Container,
    "consignment.title": Handshake,
    "warehouses.title": Warehouse,
    "stock.transfers": ArrowLeftRight,
    "stock.adjustments": SlidersHorizontal,
    "stock.counts": ClipboardCheck,
    "stock.reservations": Bookmark,
    "stock.opening_stock": PackagePlus,
    "stock.cost_adjustment": BadgeDollarSign,
    "stock.reconciliation": GitCompare,
    "stock.reports": BarChart3,
    "catalog.products": Package,
    "catalog.categories": FolderTree,
    "catalog.brands": Tags,
    "units.title": Ruler,
    "pricing.title": Tag,
    "pricing.bulk_title": Layers,
    "catalog.import": Upload,
    "catalog.cable_rolls": Cable,
    "catalog.label_templates": Printer,
    "catalog.scale_barcodes": Barcode,
    "catalog.tax_rates": Percent,
    "search.title": Search,
    "parties.customers": Users,
    "parties.suppliers": Truck,
    "business.nav_customer_aging": Hourglass,
    "business.nav_supplier_aging": Hourglass,
    "hr.title": IdCard,
    "hr.attendance": Clock,
    "hr.payroll": Wallet,
    "hr.leaves": CalendarDays,
    "cash_accounts.title": Wallet,
    "cash_account_movements.title": Banknote,
    "expenses.title": Receipt,
    "expenses.recurring": Repeat,
    "cheques.title": ScrollText,
    "internal_transfers.title": ArrowRightLeft,
    "custody.title": Briefcase,
    "owner_transactions.title": HandCoins,
    "payment_methods.title": CreditCard,
    "payments.title": Banknote,
    "day_close.title": Lock,
    "fx.title": CircleDollarSign,
    "fx.revaluations_title": TrendingUp,
    "accounting.chart_of_accounts": Network,
    "accounting.journal_list": BookOpen,
    "accounting.journal_create": PenLine,
    "accounting.opening_balances": Scale,
    "accounting.accounting_periods": CalendarRange,
    "reconciliation.page_title": GitCompare,
    "accounting.account_mappings": Link2,
    "accounting.posting_matrix": Grid3x3,
    "fixed_assets.title": Landmark,
    "vat_returns.title": Percent,
    "business.nav_withholding_deductions": MinusCircle,
    "business.nav_withholding_rules": ListChecks,
    "business.nav_stamp_duty_assessments": Stamp,
    "business.nav_stamp_duty_rules": Stamp,
    "einvoice.title": FileCheck2,
    "einvoice.connection": Plug,
    "tax_reports.title": BarChart3,
    "reports.library_title": BarChart3,
    "collections.reports": PieChart,
    "projects.title": FolderKanban,
    "onboarding.setup_title": Rocket,
    "business.edit_settings": Settings,
    "business.branches": Store,
    "mobile.title": Smartphone,
    "members.members": UserPlus,
    "roles.roles": Shield,
    "approval.title": CheckCheck,
    "audit.title": History,
    "privacy.title": ShieldCheck,
    "attachments.title": Paperclip,
    "support.title": LifeBuoy,
    "data_quality.title": ListChecks,
    "backups.title": DatabaseBackup,
    "alerts.rules_title": BellPlus,
    "app.nav.home": Home,
    "business.businesses": Building2,
    "members.invites": Mail,
    "onboarding.help_link": CircleHelp,
    "auth.sessions": MonitorSmartphone,
    "two_factor.manage_title": KeyRound,
};

// The collapsed rail shows one glyph per section; each section needs a
// representative icon of its own (the first item's icon is a good
// shorthand for what the section is about).
const GROUP_ICONS: Record<string, Component> = {
    "dashboard.title": LayoutDashboard,
    "sales.title": ReceiptText,
    "business.nav_purchasing": ShoppingCart,
    "business.nav_inventory": Warehouse,
    "catalog.catalog": Package,
    "business.nav_parties": Users,
    "business.nav_hr": IdCard,
    "business.nav_finance_treasury": Wallet,
    "business.nav_accounting": BookOpen,
    "business.nav_tax": Percent,
    "business.nav_reports": BarChart3,
    "projects.title": FolderKanban,
    "business.settings": Settings,
};

function iconFor(key: string): Component {
    return ICONS[key] ?? Grid3x3;
}

function groupIcon(key: string): Component {
    return GROUP_ICONS[key] ?? Settings;
}

// The page URL is read defensively: the unit test mounts this layout
// with a minimal usePage mock, and a missing url must not crash it.
const currentUrl = computed(() => page.url ?? "");

// A business page can be reached at the legacy path or at the shop
// address (/s/<slug>/businesses/<id>/...). Both describe the same
// shop, so the shell reads the id from either one: the full sidebar
// and the shop name must not depend on which link the user came in
// through.
const businessId = computed<number | null>(() => {
    const match = currentUrl.value.match(
        /^(?:\/s\/[a-z0-9](?:[a-z0-9-]{1,28}[a-z0-9]))?\/businesses\/(\d+)/,
    );
    return match ? Number(match[1]) : null;
});
const businessName = computed(() => page.props.business?.name ?? null);

interface NavItem {
    href: string;
    label: string;
    permission?: string;
    /** Every one of these is required (used where a page needs two). */
    permissions?: string[];
    exact?: boolean;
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
        // The branches entry is the business page itself: no trailing
        // slash, and it must match exactly — as a prefix it lit up on
        // every business page and never on its own.
        href: path === "" ? `/businesses/${id}` : `/businesses/${id}/${path}`,
        label,
        permission,
        exact: path === "",
    });

    // The four core statements are also linked directly under التقارير.
    // Each needs reports.view AND the profit permission the report
    // itself is gated on, so a role that cannot open the report never
    // sees the link.
    const statement = (report: string, label: string): NavItem => ({
        href: `/businesses/${id}/reports/${report}`,
        label,
        permissions: ["reports.view", "sales.view_profit"],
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
            // HR is its own top-level group (owner, Dec 2026): a big
            // section with the four screens underneath, like the
            // customers group, instead of sitting inside it.
            title: "business.nav_hr",
            items: [
                item("hr/employees", "hr.title", "hr.view"),
                item("hr/attendance", "hr.attendance", "hr.view"),
                item("hr/payroll", "hr.payroll", "hr.payroll"),
                item("hr/leaves", "hr.leaves", "hr.view"),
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
                statement("general_ledger", "reports.title_general_ledger"),
                statement("trial_balance", "reports.title_trial_balance"),
                statement("income_statement", "reports.title_income_statement"),
                statement("balance_sheet", "reports.title_balance_sheet"),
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
// for the current business. On a business page, missing permissions
// fail closed (no links) instead of leaking the whole menu; the
// server still guards every route either way.
const businessGroups = computed<NavGroup[]>(() => {
    const permissions = page.props.permissions;
    if (permissions === undefined) {
        return [];
    }
    const allowed = new Set(permissions);
    return allBusinessGroups.value
        .map((group) => ({
            ...group,
            items: group.items.filter((item) => {
                if (item.permissions !== undefined) {
                    return item.permissions.every((permission) => allowed.has(permission));
                }
                return item.permission === undefined || allowed.has(item.permission);
            }),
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
            if (url === item.href || (!item.exact && url.startsWith(`${item.href}/`))) {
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

// Sidebar groups behave as an accordion: exactly one section is open at
// a time, so the menu never turns into a wall of links (the owner's
// call, Dec 2026). Opening a section closes the previous one, and
// navigating to a page re-anchors the open section on that page's own
// section — the previous one does not stay open behind it. The open
// section is in-memory only (E1.9: no browser storage APIs anywhere in
// the frontend).
const openGroup = ref<string | null>(null);

watch(
    activeGroupTitle,
    (title) => {
        // Re-anchor on navigation; no active section means every section
        // is closed rather than the last one lingering.
        openGroup.value = title;
    },
    { immediate: true },
);

function isGroupOpen(key: string): boolean {
    return openGroup.value === key;
}

function toggleGroup(key: string): void {
    openGroup.value = isGroupOpen(key) ? null : key;
}

// On the icon rail a section has no room for its links: clicking the
// section icon unfolds the rail with that section open, which is the
// shortest path from "I see the glyph" to "I see the page".
function openFromRail(key: string): void {
    openGroup.value = key;
    if (collapsed.value) {
        toggleCollapsed();
    }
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
    if (
        businessId.value !== null &&
        (href === `/businesses/${businessId.value}` ||
            href.startsWith(`/businesses/${businessId.value}/`))
    ) {
        return href === activeBusinessHref.value;
    }
    return url === href || url.startsWith(`${href}/`);
}

// Closing the drawer on navigation: on phones the sidebar covers the
// page, so it must get out of the way as soon as a link is used.
watch(currentUrl, () => {
    sidebarOpen.value = false;
});

const userInitial = computed(() => (user.value?.name ?? "?").trim().charAt(0).toUpperCase());
</script>

<template>
    <div class="app-shell flex min-h-screen flex-col md:flex-row">
        <!-- Mobile scrim behind the slide-over sidebar -->
        <div
            v-if="sidebarOpen"
            class="no-print fixed inset-0 z-30 bg-[var(--overlay)] md:hidden"
            aria-hidden="true"
            @click="sidebarOpen = false"
        />

        <aside
            id="app-sidebar"
            ref="sidebarEl"
            :role="sidebarOpen ? 'dialog' : undefined"
            :aria-modal="sidebarOpen ? 'true' : undefined"
            :aria-label="$t('app.nav.menu')"
            :class="[sidebarOpen ? 'flex' : 'hidden', collapsed ? 'md:w-16' : 'md:w-60']"
            class="app-sidebar fixed inset-y-0 start-0 z-40 w-72 max-w-[85vw] shrink-0 flex-col overflow-y-auto border-e md:sticky md:top-0 md:z-auto md:flex md:h-screen md:max-w-none md:self-start"
        >
            <!-- Desktop rail: fold control only. Phones keep the brand. -->
            <div class="hidden justify-center py-3 md:flex" :class="collapsed ? '' : 'md:hidden'">
                <button
                    type="button"
                    class="grid h-8 w-8 place-items-center rounded-lg text-[var(--sidebar-ink)] hover:bg-white/10"
                    :title="$t('app.nav.expand_menu')"
                    :aria-label="$t('app.nav.expand_menu')"
                    @click="toggleCollapsed"
                >
                    <PanelLeftOpen class="h-4 w-4 rtl:-scale-x-100" />
                </button>
            </div>
            <div
                class="flex items-center justify-between gap-2 px-3 py-3.5"
                :class="collapsed ? 'md:hidden' : ''"
            >
                <a
                    href="/"
                    class="flex items-center gap-2 text-[0.95rem] font-bold tracking-tight text-white"
                    @click="sidebarOpen = false"
                >
                    <span
                        class="grid h-7 w-7 place-items-center rounded-lg bg-[#63bce6] text-[0.8rem] font-extrabold text-[#0b1521]"
                    >
                        D
                    </span>
                    {{ $t("app.name") }}
                </a>
                <button
                    type="button"
                    class="hidden h-7 w-7 place-items-center rounded-lg text-[var(--sidebar-ink)] hover:bg-white/10 md:grid"
                    :title="$t('app.nav.collapse_menu')"
                    :aria-label="$t('app.nav.collapse_menu')"
                    @click="toggleCollapsed"
                >
                    <PanelLeftClose class="h-4 w-4 rtl:-scale-x-100" />
                </button>
                <button
                    type="button"
                    class="grid h-7 w-7 place-items-center rounded-lg text-[var(--sidebar-ink)] hover:bg-white/10 md:hidden"
                    :aria-label="$t('app.actions.close')"
                    @click="sidebarOpen = false"
                >
                    <X class="h-4 w-4" />
                </button>
            </div>

            <nav class="flex flex-1 flex-col gap-4 px-2 pb-4">
                <div v-if="businessId !== null">
                    <!-- Business name: full bar when open, one glyph on the rail. -->
                    <a
                        :href="`/businesses/${businessId}`"
                        class="mb-2 flex items-center gap-2 rounded-lg bg-white/[0.06] px-2.5 py-2 text-sm font-semibold text-white hover:bg-white/10"
                        :class="collapsed ? 'md:hidden' : ''"
                        @click="sidebarOpen = false"
                    >
                        <Building2 class="h-4 w-4 shrink-0 text-[#63bce6]" />
                        <span class="truncate">{{
                            businessName ?? $t("business.businesses")
                        }}</span>
                    </a>
                    <a
                        :href="`/businesses/${businessId}`"
                        class="mb-2 hidden justify-center rounded-lg bg-white/[0.06] py-2 text-white hover:bg-white/10 md:flex"
                        :class="collapsed ? '' : 'md:hidden'"
                        :title="businessName ?? $t('business.businesses')"
                        :aria-label="businessName ?? $t('business.businesses')"
                    >
                        <Building2 class="h-4 w-4 text-[#63bce6]" />
                    </a>

                    <!-- Rail: one glyph per section. -->
                    <div
                        class="hidden flex-col gap-1 md:flex"
                        :class="collapsed ? '' : 'md:hidden'"
                    >
                        <button
                            v-for="group in businessGroups"
                            :key="`rail-${group.title}`"
                            type="button"
                            class="relative grid h-9 w-full place-items-center rounded-lg text-[var(--sidebar-ink)] hover:bg-white/10 hover:text-white"
                            :class="
                                activeGroupTitle === group.title
                                    ? 'bg-[var(--sidebar-active)] text-white'
                                    : ''
                            "
                            :title="$t(group.title)"
                            :aria-label="$t(group.title)"
                            @click="openFromRail(group.title)"
                        >
                            <component :is="groupIcon(group.title)" class="h-4 w-4" />
                            <span
                                v-if="activeGroupTitle === group.title"
                                class="absolute inset-y-1.5 start-0 w-0.5 rounded-full bg-[#63bce6]"
                            />
                        </button>
                    </div>

                    <!-- Open rail: sections with their links. -->
                    <div :class="collapsed ? 'md:hidden' : ''">
                        <div v-for="group in businessGroups" :key="group.title" class="mt-1">
                            <button
                                type="button"
                                class="app-sidebar-group"
                                :aria-expanded="isGroupOpen(group.title)"
                                @click="toggleGroup(group.title)"
                            >
                                <span class="flex min-w-0 items-center gap-2">
                                    <component
                                        :is="groupIcon(group.title)"
                                        class="hidden h-3.5 w-3.5 shrink-0 text-[#63bce6] md:block"
                                    />
                                    <span class="truncate">{{ $t(group.title) }}</span>
                                </span>
                                <ChevronDown
                                    class="h-3.5 w-3.5 shrink-0 transition-transform"
                                    :class="
                                        isGroupOpen(group.title)
                                            ? ''
                                            : locale === 'ar'
                                              ? 'rotate-90'
                                              : '-rotate-90'
                                    "
                                />
                            </button>
                            <div v-show="isGroupOpen(group.title)" class="mt-0.5 flex flex-col">
                                <a
                                    v-for="item in group.items"
                                    :key="item.href"
                                    :href="item.href"
                                    class="app-sidebar-link"
                                    :aria-current="isActive(item.href) ? 'page' : undefined"
                                    @click="sidebarOpen = false"
                                >
                                    <component
                                        :is="iconFor(item.label)"
                                        class="hidden h-3.5 w-3.5 shrink-0 md:block"
                                    />
                                    <span class="truncate">{{ $t(item.label) }}</span>
                                </a>
                            </div>
                        </div>
                    </div>
                </div>

                <div>
                    <p
                        class="px-2.5 pb-1 text-[0.68rem] font-bold tracking-wide text-[#8fa6bd] uppercase"
                        :class="collapsed ? 'md:hidden' : ''"
                    >
                        {{ $t("app.nav.general") }}
                    </p>
                    <div
                        class="mb-1 hidden h-px bg-white/10 md:block"
                        :class="collapsed ? '' : 'md:hidden'"
                        aria-hidden="true"
                    />
                    <div class="flex flex-col">
                        <template v-for="item in generalItems" :key="item.href">
                            <a
                                v-if="item.href === '/' || item.href === '/help/manual' || user"
                                :href="item.href"
                                class="app-sidebar-link"
                                :class="collapsed ? 'justify-center' : ''"
                                :aria-current="isActive(item.href, true) ? 'page' : undefined"
                                :title="collapsed ? $t(item.label) : undefined"
                                :aria-label="$t(item.label)"
                                @click="sidebarOpen = false"
                            >
                                <component
                                    :is="iconFor(item.label)"
                                    class="hidden h-3.5 w-3.5 shrink-0 md:block"
                                />
                                <span class="truncate" :class="collapsed ? 'md:hidden' : ''">
                                    {{ $t(item.label) }}
                                </span>
                            </a>
                        </template>
                    </div>
                </div>

                <div v-if="user">
                    <p
                        class="px-2.5 pb-1 text-[0.68rem] font-bold tracking-wide text-[#8fa6bd] uppercase"
                        :class="collapsed ? 'md:hidden' : ''"
                    >
                        {{ $t("app.nav.account") }}
                    </p>
                    <div
                        class="mb-1 hidden h-px bg-white/10 md:block"
                        :class="collapsed ? '' : 'md:hidden'"
                        aria-hidden="true"
                    />
                    <div class="flex flex-col">
                        <a
                            href="/profile"
                            class="app-sidebar-link"
                            :class="collapsed ? 'justify-center' : ''"
                            :aria-current="isActive('/profile', true) ? 'page' : undefined"
                            :title="collapsed ? user.name : undefined"
                            :aria-label="user.name"
                            @click="sidebarOpen = false"
                        >
                            <ShieldCheck class="hidden h-3.5 w-3.5 shrink-0 md:block" />
                            <span class="truncate" :class="collapsed ? 'md:hidden' : ''">
                                {{ user.name }}
                            </span>
                        </a>
                        <a
                            v-for="item in accountItems"
                            :key="item.href"
                            :href="item.href"
                            class="app-sidebar-link"
                            :class="collapsed ? 'justify-center' : ''"
                            :aria-current="isActive(item.href, true) ? 'page' : undefined"
                            :title="collapsed ? $t(item.label) : undefined"
                            :aria-label="$t(item.label)"
                            @click="sidebarOpen = false"
                        >
                            <component
                                :is="iconFor(item.label)"
                                class="hidden h-3.5 w-3.5 shrink-0 md:block"
                            />
                            <span class="truncate" :class="collapsed ? 'md:hidden' : ''">
                                {{ $t(item.label) }}
                            </span>
                        </a>
                    </div>
                </div>

                <a
                    v-else
                    href="/login"
                    class="app-sidebar-link"
                    :class="collapsed ? 'justify-center' : ''"
                    :title="collapsed ? $t('auth.login') : undefined"
                    :aria-label="$t('auth.login')"
                    @click="sidebarOpen = false"
                >
                    <span class="truncate" :class="collapsed ? 'md:hidden' : ''">
                        {{ $t("auth.login") }}
                    </span>
                </a>
            </nav>

            <div class="mt-auto border-t border-white/10 px-2 py-2">
                <ThemeToggle variant="sidebar" :class="collapsed ? 'md:hidden' : ''" />
                <div class="hidden justify-center md:flex" :class="collapsed ? '' : 'md:hidden'">
                    <ThemeToggle variant="header" />
                </div>
                <a
                    v-if="user"
                    href="/profile"
                    class="mt-1 flex w-full items-center gap-2 rounded-lg px-2 py-1.5 text-xs font-semibold text-[var(--sidebar-ink)] hover:bg-white/10"
                    :class="collapsed ? 'justify-center md:px-0' : ''"
                    :title="$t('auth.profile_title')"
                    :aria-label="user.name"
                    :aria-current="isActive('/profile', true) ? 'page' : undefined"
                    @click="sidebarOpen = false"
                >
                    <span
                        class="grid h-6 w-6 shrink-0 place-items-center rounded-full bg-[#63bce6] text-[0.7rem] font-extrabold text-[#0b1521]"
                        aria-hidden="true"
                    >
                        {{ userInitial }}
                    </span>
                    <span class="truncate" :class="collapsed ? 'md:hidden' : ''">
                        {{ user.name }}
                    </span>
                </a>
            </div>
        </aside>

        <div class="flex min-w-0 flex-1 flex-col">
            <ConnectivityBanner class="no-print" />
            <div
                v-if="sandboxBusiness"
                class="no-print border-b border-[var(--warn-line)] bg-[var(--warn-bg)] px-4 py-1.5 text-center text-xs font-semibold text-[var(--warn)]"
                role="alert"
            >
                {{ $t("onboarding.sandbox_banner") }}
            </div>

            <header class="app-header sticky top-0 z-20 border-b">
                <div class="flex items-center justify-between gap-3 px-3 py-2.5 sm:px-5">
                    <div class="flex min-w-0 items-center gap-2">
                        <button
                            ref="menuButtonEl"
                            type="button"
                            class="icon-btn md:hidden"
                            :aria-label="$t('app.nav.menu')"
                            :aria-expanded="sidebarOpen"
                            aria-controls="app-sidebar"
                            @click="sidebarOpen = !sidebarOpen"
                        >
                            <Menu class="h-4 w-4" />
                        </button>
                        <span class="text-ink truncate text-sm font-semibold">
                            {{ businessName ?? $t("app.name") }}
                        </span>
                    </div>

                    <div class="flex items-center gap-1.5">
                        <ThemeToggle />
                        <button
                            type="button"
                            class="icon-btn"
                            :aria-label="$t('app.actions.language')"
                            :title="$t('app.actions.language')"
                            @click="switchLocale"
                        >
                            <Globe class="h-4 w-4" />
                            <span class="hidden sm:inline">
                                {{
                                    otherLocale === "ar"
                                        ? $t("app.actions.switch_to_arabic")
                                        : $t("app.actions.switch_to_english")
                                }}
                            </span>
                        </button>
                        <a
                            v-if="user"
                            href="/profile"
                            class="grid h-9 w-9 shrink-0 place-items-center rounded-full bg-[var(--solid)] text-xs font-bold text-white"
                            :title="$t('auth.profile_title')"
                            :aria-label="$t('auth.profile_title')"
                            :aria-current="isActive('/profile', true) ? 'page' : undefined"
                        >
                            {{ userInitial }}
                        </a>
                    </div>
                </div>
            </header>

            <main class="mx-auto w-full max-w-6xl flex-1 px-3 py-4 sm:px-5 sm:py-6">
                <TrialBanner class="no-print" />
                <slot />
            </main>

            <footer class="app-footer border-line/70 border-t">
                <p class="text-ink-muted mx-auto max-w-6xl px-4 py-4 text-center text-xs">
                    {{ $t("app.footer.tagline") }}
                </p>
            </footer>

            <Toast class="no-print" />
        </div>
    </div>
</template>
