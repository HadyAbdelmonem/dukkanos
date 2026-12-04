<script setup lang="ts">
// Executive & account-level dashboard (F10.1, E10.1): one read-only
// page over the source ledgers. Net sales is accrual, collections
// is cash — each tile carries its basis and drills down to the
// filtered list it reconciles to. Profit is absent (not zero)
// without sales.view_profit; a balance is absent (not zero)
// without cash_account.view_balances on that account.
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";
import EstimateBadge from "../../../Components/EstimateBadge.vue";

interface EstimateData {
    total: number;
    by_type: Record<string, number>;
}

interface MethodRow {
    code: string;
    name_ar: string;
    name_en: string | null;
    total: string;
}

interface AccountRow {
    id: number;
    name_ar: string;
    name_en: string | null;
    type: string;
    currency: string;
    branch_id: number | null;
    balance: string | null;
}

interface FlowRow {
    account_id: number;
    name_ar: string;
    currency: string;
    inflows: string;
    outflows: string;
    net: string;
}

interface TrendRow {
    date: string;
    net_sales: string;
    invoice_count: number;
}

interface TopProductRow {
    product_id: number;
    name_ar: string;
    quantity: string;
    revenue: string;
}

interface CategoryRow {
    category_id: number | null;
    name_ar: string;
    revenue: string;
}

interface BranchRow {
    branch_id: number;
    name_ar: string;
    net_sales: string;
    collections: string;
    expenses: string;
}

interface StockAlertRow {
    product_id: number;
    product_name: string;
    sku: string;
    on_hand: string;
    minimum_stock: string;
    suggested_quantity: string;
    reasons: string[];
}

interface VarianceRow {
    kind: string;
    label: string;
    variance: string;
    has_drift: boolean;
    url: string;
}

interface DashboardData {
    business_id: number;
    from: string;
    to: string;
    branch_id: number | null;
    today: string;
    sales: {
        net_sales: string;
        invoice_count: number;
        average_invoice: string;
        refunds: string;
        basis: string;
    };
    collections: { total: string; by_method: MethodRow[]; basis: string };
    receivables: string;
    payables: string;
    expenses: string;
    gross_profit: {
        net_revenue: string;
        cost: string;
        profit: string;
        margin_percent: string | null;
    } | null;
    accounts: {
        rows: AccountRow[];
        combined_total: string | null;
        combined_currency: string | null;
    };
    flows_by_account: FlowRow[];
    transfers: { in: string; out: string };
    unapplied_credits: { total: string; count: number };
    sales_trend: TrendRow[];
    top_products: TopProductRow[];
    category_mix: CategoryRow[];
    branch_comparison: BranchRow[];
    stock_alerts: { count: number; rows: StockAlertRow[] };
    due_cheques: { count: number; total: string; overdue_count: number; overdue_total: string };
    variances: VarianceRow[];
    drill_down_urls: Record<string, string>;
}

const props = defineProps<{
    business: { id: number; name: string };
    branches: { id: number; name_ar: string }[];
    dashboard: DashboardData;
    estimates: EstimateData;
}>();

const filterForm = useForm<{
    from: string;
    to: string;
    branch_id: string;
}>({
    from: props.dashboard.from,
    to: props.dashboard.to,
    branch_id: props.dashboard.branch_id === null ? "" : String(props.dashboard.branch_id),
});

const applyFilter = (): void => {
    filterForm.get(`/businesses/${props.business.id}/dashboard`, {
        preserveState: false,
    });
};

const varianceClass = (variance: string): string =>
    variance === "0.0000" ? "text-green-700" : "text-red-700 font-bold";
</script>

<template>
    <AppLayout :title="$t('dashboard.title')">
        <div class="flex flex-wrap items-center gap-2">
            <h1 class="text-xl font-bold">{{ $t("dashboard.title") }}</h1>
            <EstimateBadge
                v-if="props.estimates.total > 0"
                :reason="
                    props.estimates.total === 1
                        ? $t('estimates.drafts_in_period_one')
                        : $t('estimates.drafts_in_period', { count: String(props.estimates.total) })
                "
            />
        </div>
        <p class="text-sm text-slate-500">{{ props.business.name }}</p>
        <p class="mt-1 text-sm text-slate-500">
            {{ $t("onboarding.dashboard_hint") }}
            <a href="/help/manual" class="font-medium text-cyan-700 hover:underline">
                {{ $t("onboarding.help_link") }}
            </a>
        </p>

        <form class="mt-4 flex flex-wrap items-end gap-3" @submit.prevent="applyFilter">
            <label class="text-sm">
                {{ $t("dashboard.from") }}
                <input
                    v-model="filterForm.from"
                    type="date"
                    class="ms-1 rounded border px-2 py-1"
                />
            </label>
            <label class="text-sm">
                {{ $t("dashboard.to") }}
                <input v-model="filterForm.to" type="date" class="ms-1 rounded border px-2 py-1" />
            </label>
            <label class="text-sm">
                {{ $t("dashboard.branch") }}
                <select v-model="filterForm.branch_id" class="ms-1 rounded border px-2 py-1">
                    <option value="">{{ $t("dashboard.all_branches") }}</option>
                    <option
                        v-for="branch in props.branches"
                        :key="branch.id"
                        :value="String(branch.id)"
                    >
                        {{ branch.name_ar }}
                    </option>
                </select>
            </label>
            <button type="submit" class="rounded bg-slate-900 px-3 py-1 text-sm text-white">
                {{ $t("app.actions.show") }}
            </button>
        </form>

        <div class="mt-4 grid grid-cols-2 gap-3 md:grid-cols-4">
            <a
                :href="props.dashboard.drill_down_urls.sales"
                class="rounded border p-3 hover:bg-slate-50"
            >
                <div class="text-sm text-slate-500">{{ $t("dashboard.net_sales") }}</div>
                <div class="text-lg font-bold">{{ props.dashboard.sales.net_sales }}</div>
                <div class="text-xs text-slate-500">
                    {{ $t("dashboard.accrual_basis") }} · {{ $t("dashboard.invoice_count") }}:
                    {{ props.dashboard.sales.invoice_count }} ·
                    {{ $t("dashboard.average_invoice") }}:
                    {{ props.dashboard.sales.average_invoice }}
                </div>
            </a>
            <a
                :href="props.dashboard.drill_down_urls.collections"
                class="rounded border p-3 hover:bg-slate-50"
            >
                <div class="text-sm text-slate-500">{{ $t("dashboard.collections") }}</div>
                <div class="text-lg font-bold">{{ props.dashboard.collections.total }}</div>
                <div class="text-xs text-slate-500">{{ $t("dashboard.cash_basis") }}</div>
            </a>
            <a
                :href="props.dashboard.drill_down_urls.receivables"
                class="rounded border p-3 hover:bg-slate-50"
            >
                <div class="text-sm text-slate-500">{{ $t("dashboard.receivables") }}</div>
                <div class="text-lg font-bold">{{ props.dashboard.receivables }}</div>
                <div class="text-xs text-slate-500">{{ $t("dashboard.as_of_now") }}</div>
            </a>
            <a
                :href="props.dashboard.drill_down_urls.payables"
                class="rounded border p-3 hover:bg-slate-50"
            >
                <div class="text-sm text-slate-500">{{ $t("dashboard.payables") }}</div>
                <div class="text-lg font-bold">{{ props.dashboard.payables }}</div>
                <div class="text-xs text-slate-500">{{ $t("dashboard.as_of_now") }}</div>
            </a>
            <a
                :href="props.dashboard.drill_down_urls.expenses"
                class="rounded border p-3 hover:bg-slate-50"
            >
                <div class="text-sm text-slate-500">{{ $t("dashboard.expenses") }}</div>
                <div class="text-lg font-bold">{{ props.dashboard.expenses }}</div>
                <div class="text-xs text-slate-500">{{ $t("dashboard.accrual_basis") }}</div>
            </a>
            <div v-if="props.dashboard.gross_profit" class="rounded border p-3">
                <div class="text-sm text-slate-500">{{ $t("dashboard.gross_profit") }}</div>
                <div class="text-lg font-bold">{{ props.dashboard.gross_profit.profit }}</div>
                <div class="text-xs text-slate-500">
                    {{ $t("dashboard.net_revenue") }}:
                    {{ props.dashboard.gross_profit.net_revenue }} · {{ $t("dashboard.cost") }}:
                    {{ props.dashboard.gross_profit.cost }}
                    <span v-if="props.dashboard.gross_profit.margin_percent !== null">
                        · {{ $t("dashboard.margin_percent") }}:
                        {{ props.dashboard.gross_profit.margin_percent }}%
                    </span>
                </div>
            </div>
            <a
                :href="props.dashboard.drill_down_urls.cheques"
                class="rounded border p-3 hover:bg-slate-50"
            >
                <div class="text-sm text-slate-500">{{ $t("dashboard.due_cheques") }}</div>
                <div class="text-lg font-bold">{{ props.dashboard.due_cheques.total }}</div>
                <div class="text-xs text-slate-500">
                    {{ $t("dashboard.count") }}: {{ props.dashboard.due_cheques.count }}
                    <span v-if="props.dashboard.due_cheques.overdue_count > 0" class="text-red-700">
                        · {{ $t("dashboard.overdue") }}:
                        {{ props.dashboard.due_cheques.overdue_count }} ({{
                            props.dashboard.due_cheques.overdue_total
                        }})
                    </span>
                </div>
            </a>
            <div class="rounded border p-3">
                <div class="text-sm text-slate-500">{{ $t("dashboard.unapplied_credits") }}</div>
                <div class="text-lg font-bold">{{ props.dashboard.unapplied_credits.total }}</div>
                <div class="text-xs text-slate-500">
                    {{ $t("dashboard.count") }}: {{ props.dashboard.unapplied_credits.count }}
                </div>
            </div>
        </div>

        <h2 class="mt-6 text-lg font-bold">{{ $t("dashboard.accounts") }}</h2>
        <table class="mt-2 w-full text-sm">
            <thead>
                <tr class="border-b text-start">
                    <th class="py-1 text-start">{{ $t("dashboard.account") }}</th>
                    <th class="py-1 text-start">{{ $t("dashboard.type") }}</th>
                    <th class="py-1 text-start">{{ $t("dashboard.currency") }}</th>
                    <th class="py-1 text-start">{{ $t("dashboard.balance") }}</th>
                </tr>
            </thead>
            <tbody>
                <tr
                    v-for="account in props.dashboard.accounts.rows"
                    :key="account.id"
                    class="border-b"
                >
                    <td class="py-1">{{ account.name_ar }}</td>
                    <td class="py-1">{{ account.type }}</td>
                    <td class="py-1">{{ account.currency }}</td>
                    <td class="py-1">{{ account.balance ?? $t("dashboard.not_visible") }}</td>
                </tr>
            </tbody>
        </table>
        <p v-if="props.dashboard.accounts.combined_total !== null" class="mt-1 text-sm">
            {{ $t("dashboard.combined_total") }}: {{ props.dashboard.accounts.combined_total }}
            {{ props.dashboard.accounts.combined_currency }}
        </p>

        <h2 class="mt-6 text-lg font-bold">{{ $t("dashboard.sales_trend") }}</h2>
        <table class="mt-2 w-full text-sm">
            <thead>
                <tr class="border-b text-start">
                    <th class="py-1 text-start">{{ $t("dashboard.date") }}</th>
                    <th class="py-1 text-start">{{ $t("dashboard.net_sales") }}</th>
                    <th class="py-1 text-start">{{ $t("dashboard.invoice_count") }}</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="day in props.dashboard.sales_trend" :key="day.date" class="border-b">
                    <td class="py-1">{{ day.date }}</td>
                    <td class="py-1">{{ day.net_sales }}</td>
                    <td class="py-1">{{ day.invoice_count }}</td>
                </tr>
            </tbody>
        </table>

        <h2 class="mt-6 text-lg font-bold">{{ $t("dashboard.collections_by_method") }}</h2>
        <table class="mt-2 w-full text-sm">
            <thead>
                <tr class="border-b text-start">
                    <th class="py-1 text-start">{{ $t("dashboard.method") }}</th>
                    <th class="py-1 text-start">{{ $t("dashboard.total") }}</th>
                </tr>
            </thead>
            <tbody>
                <tr
                    v-for="method in props.dashboard.collections.by_method"
                    :key="method.code"
                    class="border-b"
                >
                    <td class="py-1">{{ method.name_ar }}</td>
                    <td class="py-1">{{ method.total }}</td>
                </tr>
            </tbody>
        </table>

        <h2 class="mt-6 text-lg font-bold">{{ $t("dashboard.flows_by_account") }}</h2>
        <table class="mt-2 w-full text-sm">
            <thead>
                <tr class="border-b text-start">
                    <th class="py-1 text-start">{{ $t("dashboard.account") }}</th>
                    <th class="py-1 text-start">{{ $t("dashboard.inflows") }}</th>
                    <th class="py-1 text-start">{{ $t("dashboard.outflows") }}</th>
                    <th class="py-1 text-start">{{ $t("dashboard.net") }}</th>
                </tr>
            </thead>
            <tbody>
                <tr
                    v-for="flow in props.dashboard.flows_by_account"
                    :key="flow.account_id"
                    class="border-b"
                >
                    <td class="py-1">{{ flow.name_ar }}</td>
                    <td class="py-1">{{ flow.inflows }}</td>
                    <td class="py-1">{{ flow.outflows }}</td>
                    <td class="py-1">{{ flow.net }}</td>
                </tr>
            </tbody>
        </table>
        <p class="mt-1 text-sm text-slate-500">{{ $t("dashboard.transfers_note") }}</p>
        <p class="text-sm">
            {{ $t("dashboard.transfers_in") }}: {{ props.dashboard.transfers.in }} ·
            {{ $t("dashboard.transfers_out") }}: {{ props.dashboard.transfers.out }}
        </p>

        <h2 class="mt-6 text-lg font-bold">{{ $t("dashboard.top_products") }}</h2>
        <table class="mt-2 w-full text-sm">
            <thead>
                <tr class="border-b text-start">
                    <th class="py-1 text-start">{{ $t("dashboard.product") }}</th>
                    <th class="py-1 text-start">{{ $t("dashboard.quantity") }}</th>
                    <th class="py-1 text-start">{{ $t("dashboard.revenue") }}</th>
                </tr>
            </thead>
            <tbody>
                <tr
                    v-for="product in props.dashboard.top_products"
                    :key="product.product_id"
                    class="border-b"
                >
                    <td class="py-1">{{ product.name_ar }}</td>
                    <td class="py-1">{{ product.quantity }}</td>
                    <td class="py-1">{{ product.revenue }}</td>
                </tr>
            </tbody>
        </table>

        <h2 class="mt-6 text-lg font-bold">{{ $t("dashboard.category_mix") }}</h2>
        <table class="mt-2 w-full text-sm">
            <thead>
                <tr class="border-b text-start">
                    <th class="py-1 text-start">{{ $t("dashboard.category") }}</th>
                    <th class="py-1 text-start">{{ $t("dashboard.revenue") }}</th>
                </tr>
            </thead>
            <tbody>
                <tr
                    v-for="row in props.dashboard.category_mix"
                    :key="row.category_id ?? 0"
                    class="border-b"
                >
                    <td class="py-1">{{ row.name_ar }}</td>
                    <td class="py-1">{{ row.revenue }}</td>
                </tr>
            </tbody>
        </table>

        <h2 class="mt-6 text-lg font-bold">{{ $t("dashboard.branch_comparison") }}</h2>
        <table class="mt-2 w-full text-sm">
            <thead>
                <tr class="border-b text-start">
                    <th class="py-1 text-start">{{ $t("dashboard.branch") }}</th>
                    <th class="py-1 text-start">{{ $t("dashboard.net_sales") }}</th>
                    <th class="py-1 text-start">{{ $t("dashboard.collections") }}</th>
                    <th class="py-1 text-start">{{ $t("dashboard.expenses") }}</th>
                </tr>
            </thead>
            <tbody>
                <tr
                    v-for="row in props.dashboard.branch_comparison"
                    :key="row.branch_id"
                    class="border-b"
                >
                    <td class="py-1">{{ row.name_ar }}</td>
                    <td class="py-1">{{ row.net_sales }}</td>
                    <td class="py-1">{{ row.collections }}</td>
                    <td class="py-1">{{ row.expenses }}</td>
                </tr>
            </tbody>
        </table>

        <h2 class="mt-6 text-lg font-bold">{{ $t("dashboard.stock_alerts") }}</h2>
        <p class="text-sm">
            {{ $t("dashboard.count") }}: {{ props.dashboard.stock_alerts.count }}
            <a :href="props.dashboard.drill_down_urls.stock" class="ms-2 text-sky-700 underline">
                {{ $t("app.actions.show") }}
            </a>
        </p>
        <table class="mt-2 w-full text-sm">
            <thead>
                <tr class="border-b text-start">
                    <th class="py-1 text-start">{{ $t("dashboard.product") }}</th>
                    <th class="py-1 text-start">{{ $t("dashboard.on_hand") }}</th>
                    <th class="py-1 text-start">{{ $t("dashboard.minimum_stock") }}</th>
                    <th class="py-1 text-start">{{ $t("dashboard.suggested_quantity") }}</th>
                </tr>
            </thead>
            <tbody>
                <tr
                    v-for="row in props.dashboard.stock_alerts.rows"
                    :key="row.product_id"
                    class="border-b"
                >
                    <td class="py-1">{{ row.product_name }}</td>
                    <td class="py-1">{{ row.on_hand }}</td>
                    <td class="py-1">{{ row.minimum_stock }}</td>
                    <td class="py-1">{{ row.suggested_quantity }}</td>
                </tr>
            </tbody>
        </table>

        <h2 class="mt-6 text-lg font-bold">{{ $t("dashboard.variances") }}</h2>
        <p v-if="props.dashboard.variances.length === 0" class="mt-2 text-sm text-green-700">
            {{ $t("dashboard.no_variances") }}
        </p>
        <table v-else class="mt-2 w-full text-sm">
            <thead>
                <tr class="border-b text-start">
                    <th class="py-1 text-start">{{ $t("dashboard.account") }}</th>
                    <th class="py-1 text-start">{{ $t("dashboard.variance") }}</th>
                </tr>
            </thead>
            <tbody>
                <tr
                    v-for="row in props.dashboard.variances"
                    :key="row.kind + row.url"
                    class="border-b"
                >
                    <td class="py-1">
                        <a :href="row.url" class="text-sky-700 underline">{{ row.label }}</a>
                        <span
                            v-if="row.has_drift"
                            class="ms-2 rounded bg-amber-100 px-2 py-0.5 text-amber-800"
                        >
                            {{ $t("dashboard.has_drift") }}
                        </span>
                    </td>
                    <td class="py-1" :class="varianceClass(row.variance)">{{ row.variance }}</td>
                </tr>
            </tbody>
        </table>
    </AppLayout>
</template>
