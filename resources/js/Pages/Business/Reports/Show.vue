<script setup lang="ts">
import DateField from "../../../Components/DateField.vue";
// Generic report runner page (F10.2): columns, rows and totals
// all come from ReportService. Every value is a pre-formatted
// string (money 4dp, quantities 3dp); a null cell means "hidden
// by permission" and renders as a dash, never as zero.
//
// Financial statements (F11.1) add a `kind` on each row:
// 'account' | 'line' (plain rows), 'section' (bold group
// header) and 'total' (bold subtotal row). Rows may carry a
// `url` — linked from the `name` column, or from the `entry`
// column on general-ledger rows.
import { computed, onUnmounted, ref, watch } from "vue";
import { trans } from "laravel-vue-i18n";
import { useForm } from "@inertiajs/vue3";
import { formatCalendarDate, money } from "../../../utils/format";
import AppLayout from "../../../Layouts/AppLayout.vue";
import EstimateBadge from "../../../Components/EstimateBadge.vue";
import FieldError from "../../../Components/FieldError.vue";
import PrintButton from "../../../Components/PrintButton.vue";

interface EstimateData {
    total: number;
    by_type: Record<string, number>;
}

interface ReportColumn {
    key: string;
    label: string;
}

interface ReportData {
    id: string;
    basis: string;
    currency: string;
    from: string;
    to: string;
    branch_id: number | null;
    columns: ReportColumn[];
    rows: Record<string, string | number | null>[];
    totals: Record<string, string | null>;
    closing?: { label: string; value: string } | null;
    note: string | null;
}

const props = defineProps<{
    business: { id: number; name: string };
    branches: { id: number; name_ar: string }[];
    report: ReportData;
    estimates: EstimateData;
    // General-ledger drill-down: the account list (null for every
    // other report) and the account already picked.
    accounts?: { id: number; code: string; name_ar: string }[] | null;
    accountId?: number | null;
}>();

const filterForm = useForm<{
    from: string;
    to: string;
    branch_id: string;
    account_id: string;
}>({
    from: props.report.from,
    to: props.report.to,
    branch_id: props.report.branch_id === null ? "" : String(props.report.branch_id),
    account_id: props.accountId === null || props.accountId === undefined ? "" : String(props.accountId),
});

const applyFilter = (): void => {
    filterForm.get(`/businesses/${props.business.id}/reports/${props.report.id}`, {
        preserveState: false,
    });
};

const cellText = (value: string | number | null | undefined): string =>
    value === null || value === undefined ? "—" : String(value);

const moneyColumns = new Set([
    "amount",
    "total_amount",
    "gross_sales",
    "refunds",
    "net_sales",
    "collections",
    "net_revenue",
    "cost",
    "profit",
    "discount_amount",
    "value_amount",
    "last_price",
    "average_price",
    "current_price",
    "purchase_total",
    "paid",
    "outstanding",
    "last_cost",
    "average_cost",
    "difference",
    "current",
    "bucket_1_30",
    "bucket_31_60",
    "bucket_61_90",
    "bucket_90_plus",
    "total",
    "total_base",
    "agreed_unit_cost",
    "returned",
    "inflows",
    "outflows",
    "net",
    "unapplied_amount",
    "allocated_amount",
    "variance",
    "balance",
    "sub_ledger",
    "gl",
    "net_amount",
    "cost_amount",
    "loss_amount",
    "expected_amount",
    "counted_amount",
    "unit_cost",
]);

function displayCell(key: string, value: string | number | null | undefined): string {
    // Summary "value" combines whole-number counts with decimal money strings.
    if (
        moneyColumns.has(key) ||
        (key === "value" && typeof value === "string" && /^-?\d+\.\d{4}$/.test(value))
    ) {
        return money(value, null);
    }
    // One date shape everywhere: ISO date/datetime cells from
    // ReportService display dd/mm/yyyy (stored values unchanged).
    if (typeof value === "string") {
        const dateTime = /^(\d{4}-\d{2}-\d{2})[ T](\d{2}:\d{2})/.exec(value);
        if (dateTime) {
            return `${formatCalendarDate(dateTime[1])} ${dateTime[2]}`;
        }
        if (/^\d{4}-\d{2}-\d{2}$/.test(value)) {
            return formatCalendarDate(value);
        }
    }
    return cellText(value);
}

const hasVisibleTotals = computed(() =>
    props.report.columns
        .slice(1)
        .some(
            (column) =>
                props.report.totals[column.key] !== null &&
                props.report.totals[column.key] !== undefined &&
                props.report.totals[column.key] !== "",
        ),
);

// Batch C: search within the returned rows + client pagination
// for large results. Totals are always the server totals for
// ALL rows (labelled as such), never recomputed from the page.
const rowQuery = ref("");
const page = ref(1);
const pageSize = 25;

const filteredRows = computed(() => {
    const needle = rowQuery.value.trim().toLowerCase();
    if (needle === "") {
        return props.report.rows;
    }
    return props.report.rows.filter((row) =>
        props.report.columns.some((column) =>
            cellText(row[column.key]).toLowerCase().includes(needle),
        ),
    );
});

const pageCount = computed(() => Math.max(1, Math.ceil(filteredRows.value.length / pageSize)));

watch(rowQuery, () => {
    page.value = 1;
});

const isOnPage = (index: number): boolean =>
    index >= (page.value - 1) * pageSize && index < page.value * pageSize;

// Report export (F10.4): request a CSV/XLSX/PDF of the same
// rows shown here. Small exports come back ready; large ones
// return 202 and this card polls the status URL until ready.
interface ReportExport {
    id: number;
    report_id: string;
    format: string;
    status: string;
    row_count: number | null;
    expires_at: string;
    download_url: string | null;
    status_url: string;
}

const exportFormat = ref("csv");
const exporting = ref(false);
const exported = ref<ReportExport | null>(null);
const exportError = ref<string | null>(null);
let exportTimer: ReturnType<typeof setTimeout> | null = null;

// Stop polling when the page is left mid-export.
onUnmounted(() => {
    if (exportTimer !== null) {
        clearTimeout(exportTimer);
    }
});

function csrfToken(): string {
    const match = document.cookie.split("; ").find((part) => part.startsWith("XSRF-TOKEN="));
    return match !== undefined ? decodeURIComponent(match.slice("XSRF-TOKEN=".length)) : "";
}

async function pollExport(statusUrl: string): Promise<void> {
    try {
        const response = await fetch(statusUrl, { headers: { Accept: "application/json" } });
        if (!response.ok) {
            exportError.value = trans("reports.export_failed");
            exporting.value = false;
            return;
        }
        const payload = (await response.json()) as { export: ReportExport };
        exported.value = payload.export;
        if (payload.export.status === "processing" || payload.export.status === "pending") {
            exportTimer = setTimeout(() => void pollExport(statusUrl), 2000);
        } else {
            exporting.value = false;
        }
    } catch {
        exportError.value = trans("reports.export_failed");
        exporting.value = false;
    }
}

async function requestExport(): Promise<void> {
    exporting.value = true;
    exportError.value = null;
    exported.value = null;
    try {
        const response = await fetch(
            `/businesses/${props.business.id}/reports/${props.report.id}/exports`,
            {
                method: "POST",
                headers: {
                    "Content-Type": "application/json",
                    Accept: "application/json",
                    "X-XSRF-TOKEN": csrfToken(),
                },
                body: JSON.stringify({
                    format: exportFormat.value,
                    from: filterForm.from,
                    to: filterForm.to,
                    branch_id: filterForm.branch_id === "" ? null : Number(filterForm.branch_id),
                    account_id:
                        filterForm.account_id === "" ? null : Number(filterForm.account_id),
                }),
            },
        );
        if (!response.ok) {
            // Surface the server's (Arabic) validation message
            // when there is one; never a raw English statusText.
            const payload = (await response.json().catch(() => null)) as {
                errors?: Record<string, string[]>;
                message?: string;
            } | null;
            const firstError =
                payload?.errors !== undefined ? Object.values(payload.errors).flat()[0] : undefined;
            exportError.value = firstError ?? trans("reports.export_failed");
            exporting.value = false;
            return;
        }
        const payload = (await response.json()) as { export: ReportExport };
        exported.value = payload.export;
        if (payload.export.status === "processing" || payload.export.status === "pending") {
            void pollExport(payload.export.status_url);
        } else {
            exporting.value = false;
        }
    } catch {
        exportError.value = trans("reports.export_failed");
        exporting.value = false;
    }
}
</script>

<template>
    <AppLayout :title="$t(`reports.title_${report.id}`)">
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-6">
            <div
                class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-slate-200 bg-white px-4 py-3"
            >
                <h1 class="text-2xl font-bold">{{ $t(`reports.title_${report.id}`) }}</h1>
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
                <span
                    class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700"
                >
                    {{ $t("reports.basis") }}: {{ $t(`reports.basis_${report.basis}`) }} ·
                    {{ report.currency }}
                </span>
                <PrintButton />
            </div>

            <form
                class="flex flex-wrap items-end gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3 print:hidden"
                @submit.prevent="applyFilter"
            >
                <label class="flex flex-col text-sm font-medium text-slate-700">
                    {{ $t("reports.from") }}
                    <DateField v-model="filterForm.from" />
                    <FieldError :message="filterForm.errors.from" />
                </label>
                <label class="flex flex-col text-sm font-medium text-slate-700">
                    {{ $t("reports.to") }}
                    <DateField v-model="filterForm.to" />
                    <FieldError :message="filterForm.errors.to" />
                </label>
                <label class="flex flex-col text-sm font-medium text-slate-700">
                    {{ $t("reports.branch") }}
                    <select
                        v-model="filterForm.branch_id"
                        class="mt-1 rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option value="">{{ $t("reports.all_branches") }}</option>
                        <option
                            v-for="branch in branches"
                            :key="branch.id"
                            :value="String(branch.id)"
                        >
                            {{ branch.name_ar }}
                        </option>
                    </select>
                    <FieldError :message="filterForm.errors.branch_id" />
                </label>
                <label
                    v-if="accounts !== null && accounts !== undefined"
                    class="flex flex-col text-sm font-medium text-slate-700"
                >
                    {{ $t("reports.account") }}
                    <select
                        v-model="filterForm.account_id"
                        class="mt-1 max-w-64 rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option value="">{{ $t("reports.all_accounts") }}</option>
                        <option
                            v-for="account in accounts"
                            :key="account.id"
                            :value="String(account.id)"
                        >
                            {{ account.code }} — {{ account.name_ar }}
                        </option>
                    </select>
                </label>
                <button
                    type="submit"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                >
                    {{ $t("reports.filter") }}
                </button>
            </form>

            <form
                class="flex flex-wrap items-end gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3 print:hidden"
                @submit.prevent="requestExport"
            >
                <label class="flex flex-col text-sm font-medium text-slate-700">
                    {{ $t("reports.export_format") }}
                    <select
                        v-model="exportFormat"
                        class="mt-1 rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option value="csv">{{ $t("reports.export_csv") }}</option>
                        <option value="xlsx">{{ $t("reports.export_xlsx") }}</option>
                        <option value="pdf">{{ $t("reports.export_pdf") }}</option>
                    </select>
                </label>
                <button
                    type="submit"
                    :disabled="exporting"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                >
                    {{ $t("reports.export_request") }}
                </button>
                <span v-if="exporting" class="text-sm text-slate-500">
                    {{ $t("reports.export_processing") }}
                </span>
                <a
                    v-if="
                        exported !== null &&
                        exported.status === 'ready' &&
                        exported.download_url !== null
                    "
                    :href="exported.download_url"
                    class="text-sm font-medium text-cyan-700 underline"
                >
                    {{ $t("reports.export_download") }}
                </a>
                <span
                    v-if="exported !== null && exported.status === 'failed'"
                    class="text-sm text-red-600"
                >
                    {{ $t("reports.export_failed") }}
                </span>
                <span v-if="exportError !== null" class="text-sm text-red-600">{{
                    exportError
                }}</span>
            </form>

            <p v-if="report.note" class="text-sm text-slate-500">{{ report.note }}</p>

            <div
                v-if="report.rows.length > 0"
                class="flex flex-wrap items-center gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3 print:hidden"
            >
                <input
                    v-model="rowQuery"
                    type="search"
                    :placeholder="$t('reports.search_rows')"
                    class="min-w-52 flex-1 rounded-lg border border-slate-300 px-3 py-2 text-sm"
                />
                <span class="text-sm text-slate-500">
                    {{
                        $t("reports.rows_shown", {
                            shown: String(Math.min(pageSize, filteredRows.length)),
                            total: String(filteredRows.length),
                        })
                    }}
                </span>
                <template v-if="pageCount > 1">
                    <button
                        type="button"
                        :disabled="page <= 1"
                        class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50 disabled:opacity-50"
                        @click="page -= 1"
                    >
                        {{ $t("reports.previous_page") }}
                    </button>
                    <span class="text-sm text-slate-500">{{ page }} / {{ pageCount }}</span>
                    <button
                        type="button"
                        :disabled="page >= pageCount"
                        class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50 disabled:opacity-50"
                        @click="page += 1"
                    >
                        {{ $t("reports.next_page") }}
                    </button>
                </template>
            </div>

            <div
                v-if="report.rows.length > 0 && filteredRows.length === 0"
                class="rounded-xl border border-slate-200 bg-white px-4 py-6 text-center text-sm text-slate-500"
            >
                {{ $t("reports.no_matching_rows") }}
            </div>

            <div
                v-else-if="report.rows.length === 0"
                class="rounded-xl border border-slate-200 bg-white px-4 py-6 text-center text-sm text-slate-500"
            >
                {{ $t("reports.no_rows") }}
            </div>

            <div v-else class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b border-slate-200 bg-slate-50 text-start">
                            <th
                                v-for="column in report.columns"
                                :key="column.key"
                                class="px-4 py-2 text-start font-medium text-slate-500"
                            >
                                {{ column.label }}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="(row, index) in filteredRows"
                            :key="index"
                            :class="{
                                hidden: !isOnPage(index),
                                'print:table-row': true,
                                'border-b': row.kind !== 'section',
                                'bg-slate-100 font-bold': row.kind === 'section',
                                'border-t-2 bg-slate-50 font-bold': row.kind === 'total',
                            }"
                        >
                            <td
                                v-for="column in report.columns"
                                :key="column.key"
                                class="px-4 py-2"
                            >
                                <a
                                    v-if="
                                        (column.key === 'name' || column.key === 'entry') &&
                                        typeof row.url === 'string' &&
                                        row.url !== ''
                                    "
                                    :href="row.url"
                                    class="font-medium text-cyan-700 underline"
                                >
                                    {{ displayCell(column.key, row[column.key]) }}
                                </a>
                                <span v-else>{{ displayCell(column.key, row[column.key]) }}</span>
                            </td>
                        </tr>
                    </tbody>
                    <tfoot v-if="hasVisibleTotals || report.closing">
                        <tr
                            v-if="report.closing"
                            class="border-t-2 bg-slate-50 font-bold"
                        >
                            <td
                                v-for="(column, index) in report.columns"
                                :key="column.key"
                                class="px-4 py-2"
                            >
                                <template v-if="index === 0">{{ report.closing.label }}</template>
                                <template v-else-if="column.key === 'balance'">{{
                                    displayCell(column.key, report.closing.value)
                                }}</template>
                            </td>
                        </tr>
                        <tr v-if="hasVisibleTotals" class="border-t bg-slate-50 font-semibold">
                            <td
                                v-for="column in report.columns"
                                :key="column.key"
                                class="px-4 py-2"
                            >
                                <template v-if="column.key === report.columns[0].key">{{
                                    $t("reports.totals_all_rows")
                                }}</template>
                                <template v-else-if="column.key in report.totals">
                                    {{ displayCell(column.key, report.totals[column.key]) }}
                                </template>
                            </td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    </AppLayout>
</template>
