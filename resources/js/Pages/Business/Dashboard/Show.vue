<script setup lang="ts">
import DateField from "../../../Components/DateField.vue";
// Executive & account-level dashboard (F10.1, E10.1): one read-only
// page over the source ledgers. Net sales is accrual, collections
// is cash — each tile carries its basis and drills down to the
// filtered list it reconciles to. Profit is absent (not zero)
// without sales.view_profit; a balance is absent (not zero)
// without cash_account.view_balances on that account.
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";
import { money } from "../../../utils/format";
import { usePage } from "@inertiajs/vue3";

const locale = (usePage().props.locale as string) ?? "ar";
import EstimateBadge from "../../../Components/EstimateBadge.vue";
import FieldError from "../../../Components/FieldError.vue";
import PrintButton from "../../../Components/PrintButton.vue";
import DashboardCharts from "../../../Components/DashboardCharts.vue";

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
    invoice_status_counts: { draft: number; posted: number; cancelled: number };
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
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <div class="flex flex-wrap items-center gap-2">
                    <h1 class="text-2xl font-bold">{{ $t("dashboard.title") }}</h1>
                    <EstimateBadge
                        v-if="props.estimates.total > 0"
                        :reason="
                            props.estimates.total === 1
                                ? $t('estimates.drafts_in_period_one')
                                : $t('estimates.drafts_in_period', {
                                      count: String(props.estimates.total),
                                  })
                        "
                    />
                </div>
                <p class="mt-1 text-sm text-slate-500">{{ props.business.name }}</p>
                <PrintButton class="mt-3" />
                <p class="mt-1 text-sm text-slate-500">
                    {{ $t("onboarding.dashboard_hint") }}
                    <a href="/help/manual" class="font-medium text-cyan-700 hover:underline">
                        {{ $t("onboarding.help_link") }}
                    </a>
                </p>
            </div>

            <form
                class="flex flex-wrap items-end gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3 print:hidden"
                @submit.prevent="applyFilter"
            >
                <label class="flex flex-col text-sm font-medium text-slate-700">
                    {{ $t("dashboard.from") }}
                    <DateField v-model="filterForm.from" />
                    <FieldError :message="filterForm.errors.from" />
                </label>
                <label class="flex flex-col text-sm font-medium text-slate-700">
                    {{ $t("dashboard.to") }}
                    <DateField v-model="filterForm.to" />
                    <FieldError :message="filterForm.errors.to" />
                </label>
                <label class="flex flex-col text-sm font-medium text-slate-700">
                    {{ $t("dashboard.branch") }}
                    <select
                        v-model="filterForm.branch_id"
                        class="mt-1 rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option value="">{{ $t("dashboard.all_branches") }}</option>
                        <option
                            v-for="branch in props.branches"
                            :key="branch.id"
                            :value="String(branch.id)"
                        >
                            {{ branch.name_ar }}
                        </option>
                    </select>
                    <FieldError :message="filterForm.errors.branch_id" />
                </label>
                <button
                    type="submit"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                >
                    {{ $t("app.actions.show") }}
                </button>
            </form>

            <div class="grid grid-cols-2 gap-3 md:grid-cols-4">
                <a
                    :href="props.dashboard.drill_down_urls.sales"
                    class="rounded-xl border border-slate-200 bg-white px-4 py-3 hover:bg-slate-50"
                >
                    <div class="text-sm text-slate-500">{{ $t("dashboard.net_sales") }}</div>
                    <div class="text-lg font-bold">
                        {{ money(props.dashboard.sales.net_sales, "EGP", locale) }}
                    </div>
                    <div class="text-xs text-slate-500">
                        {{ $t("dashboard.accrual_basis") }} · {{ $t("dashboard.invoice_count") }}:
                        {{ props.dashboard.sales.invoice_count }} ·
                        {{ $t("dashboard.average_invoice") }}:
                        {{ money(props.dashboard.sales.average_invoice, "EGP", locale) }}
                    </div>
                </a>
                <a
                    :href="props.dashboard.drill_down_urls.collections"
                    class="rounded-xl border border-slate-200 bg-white px-4 py-3 hover:bg-slate-50"
                >
                    <div class="text-sm text-slate-500">{{ $t("dashboard.collections") }}</div>
                    <div class="text-lg font-bold">
                        {{ money(props.dashboard.collections.total, "EGP", locale) }}
                    </div>
                    <div class="text-xs text-slate-500">{{ $t("dashboard.cash_basis") }}</div>
                </a>
                <a
                    :href="props.dashboard.drill_down_urls.receivables"
                    class="rounded-xl border border-slate-200 bg-white px-4 py-3 hover:bg-slate-50"
                >
                    <div class="text-sm text-slate-500">{{ $t("dashboard.receivables") }}</div>
                    <div class="text-lg font-bold">
                        {{ money(props.dashboard.receivables, "EGP", locale) }}
                    </div>
                    <div class="text-xs text-slate-500">{{ $t("dashboard.as_of_now") }}</div>
                </a>
                <a
                    :href="props.dashboard.drill_down_urls.payables"
                    class="rounded-xl border border-slate-200 bg-white px-4 py-3 hover:bg-slate-50"
                >
                    <div class="text-sm text-slate-500">{{ $t("dashboard.payables") }}</div>
                    <div class="text-lg font-bold">
                        {{ money(props.dashboard.payables, "EGP", locale) }}
                    </div>
                    <div class="text-xs text-slate-500">{{ $t("dashboard.as_of_now") }}</div>
                </a>
                <a
                    :href="props.dashboard.drill_down_urls.expenses"
                    class="rounded-xl border border-slate-200 bg-white px-4 py-3 hover:bg-slate-50"
                >
                    <div class="text-sm text-slate-500">{{ $t("dashboard.expenses") }}</div>
                    <div class="text-lg font-bold">
                        {{ money(props.dashboard.expenses, "EGP", locale) }}
                    </div>
                    <div class="text-xs text-slate-500">{{ $t("dashboard.accrual_basis") }}</div>
                </a>
                <div
                    v-if="props.dashboard.gross_profit"
                    class="rounded-xl border border-slate-200 bg-white px-4 py-3"
                >
                    <div class="text-sm text-slate-500">{{ $t("dashboard.gross_profit") }}</div>
                    <div class="text-lg font-bold">
                        {{ money(props.dashboard.gross_profit.profit, "EGP", locale) }}
                    </div>
                    <div class="text-xs text-slate-500">
                        {{ $t("dashboard.net_revenue") }}:
                        {{ money(props.dashboard.gross_profit.net_revenue, "EGP", locale) }} ·
                        {{ $t("dashboard.cost") }}:
                        {{ money(props.dashboard.gross_profit.cost, "EGP", locale) }}
                        <span v-if="props.dashboard.gross_profit.margin_percent !== null">
                            · {{ $t("dashboard.margin_percent") }}:
                            {{ props.dashboard.gross_profit.margin_percent }}%
                        </span>
                    </div>
                </div>
                <a
                    :href="props.dashboard.drill_down_urls.cheques"
                    class="rounded-xl border border-slate-200 bg-white px-4 py-3 hover:bg-slate-50"
                >
                    <div class="text-sm text-slate-500">{{ $t("dashboard.due_cheques") }}</div>
                    <div class="text-lg font-bold">
                        {{ money(props.dashboard.due_cheques.total, "EGP", locale) }}
                    </div>
                    <div class="text-xs text-slate-500">
                        {{ $t("dashboard.count") }}: {{ props.dashboard.due_cheques.count }}
                        <span
                            v-if="props.dashboard.due_cheques.overdue_count > 0"
                            class="text-red-700"
                        >
                            · {{ $t("dashboard.overdue") }}:
                            {{ props.dashboard.due_cheques.overdue_count }} ({{
                                money(props.dashboard.due_cheques.overdue_total, "EGP", locale)
                            }})
                        </span>
                    </div>
                </a>
                <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                    <div class="text-sm text-slate-500">
                        {{ $t("dashboard.unapplied_credits") }}
                    </div>
                    <div class="text-lg font-bold">
                        {{ money(props.dashboard.unapplied_credits.total, "EGP", locale) }}
                    </div>
                    <div class="text-xs text-slate-500">
                        {{ $t("dashboard.count") }}: {{ props.dashboard.unapplied_credits.count }}
                    </div>
                </div>
            </div>

            <DashboardCharts
                :locale="locale"
                :trend="props.dashboard.sales_trend"
                :top-products="props.dashboard.top_products"
                :status-counts="props.dashboard.invoice_status_counts"
                :accounts="props.dashboard.accounts.rows"
                :flows="props.dashboard.flows_by_account"
            />

            <section class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <h2 class="text-base font-semibold">{{ $t("dashboard.accounts") }}</h2>
                <div class="mt-3 overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="border-b border-slate-200 bg-slate-50 text-start">
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("dashboard.account") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("dashboard.type") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("dashboard.currency") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("dashboard.balance") }}
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="account in props.dashboard.accounts.rows"
                                :key="account.id"
                                class="border-b border-slate-100 last:border-0"
                            >
                                <td class="px-4 py-2">{{ account.name_ar }}</td>
                                <td class="px-4 py-2">{{ account.type }}</td>
                                <td class="px-4 py-2">{{ account.currency }}</td>
                                <td class="px-4 py-2">
                                    {{
                                        account.balance === null
                                            ? $t("dashboard.not_visible")
                                            : money(account.balance, account.currency, locale)
                                    }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <p v-if="props.dashboard.accounts.combined_total !== null" class="mt-1 text-sm">
                    {{ $t("dashboard.combined_total") }}:
                    {{ money(props.dashboard.accounts.combined_total, "EGP", locale) }}
                    {{ props.dashboard.accounts.combined_currency }}
                </p>
            </section>
            <section class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <h2 class="text-base font-semibold">{{ $t("dashboard.sales_trend") }}</h2>
                <div class="mt-3 overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="border-b border-slate-200 bg-slate-50 text-start">
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("dashboard.date") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("dashboard.net_sales") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("dashboard.invoice_count") }}
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="day in props.dashboard.sales_trend"
                                :key="day.date"
                                class="border-b border-slate-100 last:border-0"
                            >
                                <td class="px-4 py-2">{{ $date(day.date) }}</td>
                                <td class="px-4 py-2">{{ money(day.net_sales, "EGP", locale) }}</td>
                                <td class="px-4 py-2">{{ day.invoice_count }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
            <section class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <h2 class="text-base font-semibold">{{ $t("dashboard.collections_by_method") }}</h2>
                <div class="mt-3 overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="border-b border-slate-200 bg-slate-50 text-start">
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("dashboard.method") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("dashboard.total") }}
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="method in props.dashboard.collections.by_method"
                                :key="method.code"
                                class="border-b border-slate-100 last:border-0"
                            >
                                <td class="px-4 py-2">{{ method.name_ar }}</td>
                                <td class="px-4 py-2">{{ money(method.total, "EGP", locale) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
            <section class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <h2 class="text-base font-semibold">{{ $t("dashboard.flows_by_account") }}</h2>
                <div class="mt-3 overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="border-b border-slate-200 bg-slate-50 text-start">
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("dashboard.account") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("dashboard.inflows") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("dashboard.outflows") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("dashboard.net") }}
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="flow in props.dashboard.flows_by_account"
                                :key="flow.account_id"
                                class="border-b border-slate-100 last:border-0"
                            >
                                <td class="px-4 py-2">{{ flow.name_ar }}</td>
                                <td class="px-4 py-2">{{ money(flow.inflows, "EGP", locale) }}</td>
                                <td class="px-4 py-2">{{ money(flow.outflows, "EGP", locale) }}</td>
                                <td class="px-4 py-2">{{ money(flow.net, "EGP", locale) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <p class="mt-1 text-sm text-slate-500">{{ $t("dashboard.transfers_note") }}</p>
                <p class="text-sm">
                    {{ $t("dashboard.transfers_in") }}:
                    {{ money(props.dashboard.transfers.in, "EGP", locale) }} ·
                    {{ $t("dashboard.transfers_out") }}:
                    {{ money(props.dashboard.transfers.out, "EGP", locale) }}
                </p>
            </section>
            <section class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <h2 class="text-base font-semibold">{{ $t("dashboard.top_products") }}</h2>
                <div class="mt-3 overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="border-b border-slate-200 bg-slate-50 text-start">
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("dashboard.product") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("dashboard.quantity") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("dashboard.revenue") }}
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="product in props.dashboard.top_products"
                                :key="product.product_id"
                                class="border-b border-slate-100 last:border-0"
                            >
                                <td class="px-4 py-2">{{ product.name_ar }}</td>
                                <td class="px-4 py-2">{{ product.quantity }}</td>
                                <td class="px-4 py-2">
                                    {{ money(product.revenue, "EGP", locale) }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
            <section class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <h2 class="text-base font-semibold">{{ $t("dashboard.category_mix") }}</h2>
                <div class="mt-3 overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="border-b border-slate-200 bg-slate-50 text-start">
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("dashboard.category") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("dashboard.revenue") }}
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="row in props.dashboard.category_mix"
                                :key="row.category_id ?? 0"
                                class="border-b border-slate-100 last:border-0"
                            >
                                <td class="px-4 py-2">{{ row.name_ar }}</td>
                                <td class="px-4 py-2">{{ money(row.revenue, "EGP", locale) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
            <section class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <h2 class="text-base font-semibold">{{ $t("dashboard.branch_comparison") }}</h2>
                <div class="mt-3 overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="border-b border-slate-200 bg-slate-50 text-start">
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("dashboard.branch") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("dashboard.net_sales") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("dashboard.collections") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("dashboard.expenses") }}
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="row in props.dashboard.branch_comparison"
                                :key="row.branch_id"
                                class="border-b border-slate-100 last:border-0"
                            >
                                <td class="px-4 py-2">{{ row.name_ar }}</td>
                                <td class="px-4 py-2">{{ money(row.net_sales, "EGP", locale) }}</td>
                                <td class="px-4 py-2">
                                    {{ money(row.collections, "EGP", locale) }}
                                </td>
                                <td class="px-4 py-2">{{ money(row.expenses, "EGP", locale) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
            <section class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <h2 class="text-base font-semibold">{{ $t("dashboard.stock_alerts") }}</h2>
                <p class="text-sm">
                    {{ $t("dashboard.count") }}: {{ props.dashboard.stock_alerts.count }}
                    <a
                        :href="props.dashboard.drill_down_urls.stock"
                        class="ms-2 font-medium text-cyan-700 hover:underline"
                    >
                        {{ $t("app.actions.show") }}
                    </a>
                </p>
                <div class="mt-3 overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="border-b border-slate-200 bg-slate-50 text-start">
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("dashboard.product") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("dashboard.on_hand") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("dashboard.minimum_stock") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("dashboard.suggested_quantity") }}
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="row in props.dashboard.stock_alerts.rows"
                                :key="row.product_id"
                                class="border-b border-slate-100 last:border-0"
                            >
                                <td class="px-4 py-2">{{ row.product_name }}</td>
                                <td class="px-4 py-2">{{ row.on_hand }}</td>
                                <td class="px-4 py-2">{{ row.minimum_stock }}</td>
                                <td class="px-4 py-2">{{ row.suggested_quantity }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
            <section class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <h2 class="text-base font-semibold">{{ $t("dashboard.variances") }}</h2>
                <p
                    v-if="props.dashboard.variances.length === 0"
                    class="mt-2 text-sm text-green-700"
                >
                    {{ $t("dashboard.no_variances") }}
                </p>
                <div v-else class="mt-3 overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="border-b border-slate-200 bg-slate-50 text-start">
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("dashboard.account") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("dashboard.variance") }}
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="row in props.dashboard.variances"
                                :key="row.kind + row.url"
                                class="border-b border-slate-100 last:border-0"
                            >
                                <td class="px-4 py-2">
                                    <a
                                        :href="row.url"
                                        class="font-medium text-cyan-700 hover:underline"
                                        >{{ row.label }}</a
                                    >
                                    <span
                                        v-if="row.has_drift"
                                        class="ms-2 rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-800"
                                    >
                                        {{ $t("dashboard.has_drift") }}
                                    </span>
                                </td>
                                <td class="px-4 py-2" :class="varianceClass(row.variance)">
                                    {{ row.variance }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    </AppLayout>
</template>
