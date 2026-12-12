<script setup lang="ts">
import { router, usePage } from "@inertiajs/vue3";
import { computed, onUnmounted, reactive, ref } from "vue";
import Pagination from "../../../../Components/Pagination.vue";
import PrintButton from "../../../../Components/PrintButton.vue";
import AppLayout from "../../../../Layouts/AppLayout.vue";

interface TaxReport {
    id: string;
    group: string;
    basis: string;
    kind: string;
}

interface FiledReturn {
    id: number;
    period_start: string;
    period_end: string;
    net_payable: string;
    filed_at: string | null;
}

interface TaxExport {
    id: number;
    report_id: string;
    format: string;
    status: string;
    created_at: string | null;
}

const props = defineProps<{
    business: { id: number; name: string };
    reports: TaxReport[];
    filters: { group: string | null; basis: string | null; kind: string | null };
    filterOptions: { groups: string[]; bases: string[]; kinds: string[] };
    branches: { id: number; name: string }[];
    canPreview: boolean;
    filedReturns: {
        data: FiledReturn[];
        links: { url: string | null; label: string; active: boolean }[];
        total: number;
    };
    exports: {
        data: TaxExport[];
        links: { url: string | null; label: string; active: boolean }[];
        total: number;
    };
}>();

const reportFilters = reactive({
    group: props.filters.group ?? "",
    basis: props.filters.basis ?? "",
    kind: props.filters.kind ?? "",
});

function applyReportFilters(): void {
    router.get(`/businesses/${props.business.id}/tax-reports`, reportFilters, {
        preserveState: true,
        replace: true,
    });
}

function exportStatusBadgeClass(status: string): string {
    if (status === "ready") {
        return "bg-emerald-100 text-emerald-800";
    }
    if (status === "failed" || status === "expired") {
        return "bg-red-100 text-red-800";
    }
    return "bg-amber-100 text-amber-800";
}

// Export (F10.4): the same flow as the report library —
// POST to the export store, then poll the status URL until
// the file is ready. Tax reports are gated on tax.manage
// by the export controller.
const exportFormat = ref("csv");
const exportBranchId = ref<number | null>(null);
const exportFrom = ref("");
const exportTo = ref("");
const exportingId = ref<string | null>(null);
const exportError = ref<string | null>(null);
const exported = ref<TaxExport | null>(null);
let exportTimer: ReturnType<typeof setTimeout> | null = null;

// Stop polling when the page is left mid-export.
onUnmounted(() => {
    if (exportTimer !== null) {
        clearTimeout(exportTimer);
    }
});

function csrfToken(): string {
    return (
        document.cookie
            .split("; ")
            .find((row) => row.startsWith("XSRF-TOKEN="))
            ?.split("=")[1] ?? ""
    );
}

async function pollExport(statusUrl: string): Promise<void> {
    const response = await fetch(statusUrl, { headers: { Accept: "application/json" } });
    if (!response.ok) {
        exportError.value = response.statusText;
        exportingId.value = null;
        return;
    }
    const payload = (await response.json()) as { export: TaxExport };
    exported.value = payload.export;
    if (payload.export.status === "processing" || payload.export.status === "pending") {
        exportTimer = setTimeout(() => void pollExport(statusUrl), 1500);
    } else {
        exportingId.value = null;
    }
}

async function requestExport(reportId: string): Promise<void> {
    exportingId.value = reportId;
    exportError.value = null;
    exported.value = null;
    try {
        const response = await fetch(
            `/businesses/${props.business.id}/reports/${reportId}/exports`,
            {
                method: "POST",
                headers: {
                    "Content-Type": "application/json",
                    Accept: "application/json",
                    "X-XSRF-TOKEN": csrfToken(),
                },
                body: JSON.stringify({
                    format: exportFormat.value,
                    from: exportFrom.value === "" ? null : exportFrom.value,
                    to: exportTo.value === "" ? null : exportTo.value,
                    branch_id: exportBranchId.value,
                }),
            },
        );
        if (!response.ok) {
            exportError.value = response.statusText;
            exportingId.value = null;
            return;
        }
        const payload = (await response.json()) as { export: TaxExport };
        exported.value = payload.export;
        if (payload.export.status === "processing" || payload.export.status === "pending") {
            const statusUrl = `/businesses/${props.business.id}/report-exports/${payload.export.id}`;
            void pollExport(statusUrl);
        } else {
            exportingId.value = null;
        }
    } catch {
        exportError.value = "failed";
        exportingId.value = null;
    }
}
const page = usePage<{ permissions?: string[] }>();
const canManage = computed(
    () => page.props.permissions === undefined || page.props.permissions.includes("tax.manage"),
);
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h1 class="text-2xl font-bold">{{ $t("tax_reports.title") }}</h1>
                        <p class="mt-1 text-sm text-slate-500">{{ $t("tax_reports.subtitle") }}</p>
                    </div>
                    <PrintButton />
                </div>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <h2 class="text-base font-semibold">{{ $t("tax_reports.reports") }}</h2>
                <div class="mt-3 mb-4 grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <label class="block text-sm font-medium text-slate-700">
                        {{ $t("tax_reports.from") }}
                        <input
                            v-model="exportFrom"
                            type="date"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </label>
                    <label class="block text-sm font-medium text-slate-700">
                        {{ $t("tax_reports.to") }}
                        <input
                            v-model="exportTo"
                            type="date"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </label>
                    <label class="block text-sm font-medium text-slate-700">
                        {{ $t("tax_reports.branch") }}
                        <select
                            v-model="exportBranchId"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option :value="null">{{ $t("tax_reports.all_branches") }}</option>
                            <option
                                v-for="branch in props.branches"
                                :key="branch.id"
                                :value="branch.id"
                            >
                                {{ branch.name }}
                            </option>
                        </select>
                    </label>
                    <label class="block text-sm font-medium text-slate-700">
                        {{ $t("tax_reports.format") }}
                        <select
                            v-model="exportFormat"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option value="csv">CSV</option>
                            <option value="xlsx">XLSX</option>
                            <option value="pdf">PDF</option>
                        </select>
                    </label>
                </div>
                <div
                    v-if="exportError"
                    class="mb-3 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800"
                >
                    {{ $t("tax_reports.export_error") }}
                </div>
                <form
                    class="mb-3 flex flex-wrap items-end gap-3 print:hidden"
                    @submit.prevent="applyReportFilters"
                >
                    <label class="flex flex-col gap-1 text-sm">
                        {{ $t("tax_reports.group") }}
                        <select
                            v-model="reportFilters.group"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option value="">{{ $t("tax_reports.all") }}</option>
                            <option
                                v-for="group in props.filterOptions.groups"
                                :key="group"
                                :value="group"
                            >
                                {{ $t(`reports.group_${group}`) }}
                            </option>
                        </select>
                    </label>
                    <label class="flex flex-col gap-1 text-sm">
                        {{ $t("tax_reports.basis") }}
                        <select
                            v-model="reportFilters.basis"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option value="">{{ $t("tax_reports.all") }}</option>
                            <option
                                v-for="basis in props.filterOptions.bases"
                                :key="basis"
                                :value="basis"
                            >
                                {{ $t(`reports.basis_${basis}`) }}
                            </option>
                        </select>
                    </label>
                    <label class="flex flex-col gap-1 text-sm">
                        {{ $t("tax_reports.kind") }}
                        <select
                            v-model="reportFilters.kind"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option value="">{{ $t("tax_reports.all") }}</option>
                            <option
                                v-for="kind in props.filterOptions.kinds"
                                :key="kind"
                                :value="kind"
                            >
                                {{ $t(`tax_reports.kind_${kind}`) }}
                            </option>
                        </select>
                    </label>
                    <button
                        type="submit"
                        class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                    >
                        {{ $t("tax_reports.filters") }}
                    </button>
                    <a
                        :href="`/businesses/${props.business.id}/tax-reports`"
                        class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    >
                        {{ $t("tax_reports.clear_filters") }}
                    </a>
                </form>
                <div class="mt-3 overflow-x-auto rounded-xl border border-slate-200">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="bg-slate-50 text-start">
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("tax_reports.report") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("tax_reports.group") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("tax_reports.basis") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("tax_reports.kind") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500"></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="report in props.reports"
                                :key="report.id"
                                class="border-t border-slate-200"
                            >
                                <td class="px-4 py-2">
                                    <div class="font-semibold">
                                        {{ $t(`reports.title_${report.id}`) }}
                                    </div>
                                    <div
                                        v-if="report.id === 'tax_form_41'"
                                        class="text-xs text-amber-700"
                                    >
                                        {{ $t("tax_reports.form41_note") }}
                                    </div>
                                </td>
                                <td class="px-4 py-2">{{ $t(`reports.group_${report.group}`) }}</td>
                                <td class="px-4 py-2">{{ $t(`reports.basis_${report.basis}`) }}</td>
                                <td class="px-4 py-2">
                                    {{ $t(`tax_reports.kind_${report.kind}`) }}
                                </td>
                                <td class="px-4 py-2 text-end">
                                    <a
                                        v-if="props.canPreview"
                                        :href="`/businesses/${props.business.id}/reports/${report.id}`"
                                        class="me-2 rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                                    >
                                        {{ $t("tax_reports.preview") }}
                                    </a>
                                    <button
                                        v-if="canManage"
                                        type="button"
                                        class="rounded-lg bg-slate-900 px-3 py-1.5 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                                        :disabled="exportingId !== null"
                                        @click="void requestExport(report.id)"
                                    >
                                        {{
                                            exportingId === report.id
                                                ? $t("tax_reports.exporting")
                                                : $t("tax_reports.export")
                                        }}
                                    </button>
                                </td>
                            </tr>
                            <tr v-if="props.reports.length === 0">
                                <td class="px-4 py-2 text-slate-500" colspan="5">
                                    {{ $t("tax_reports.empty_reports") }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div v-if="exported && exported.status === 'ready'" class="mt-3">
                    <a
                        :href="`/businesses/${props.business.id}/report-exports/${exported.id}/download`"
                        class="text-sm font-semibold text-cyan-700 underline"
                    >
                        {{ $t("tax_reports.download") }}
                    </a>
                </div>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <h2 class="text-base font-semibold">{{ $t("tax_reports.filed_returns") }}</h2>
                <div class="mt-3 overflow-x-auto rounded-xl border border-slate-200">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="bg-slate-50 text-start">
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("tax_reports.period") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("tax_reports.net_payable") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("tax_reports.filed_at") }}
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="ret in props.filedReturns.data"
                                :key="ret.id"
                                class="border-t border-slate-200"
                            >
                                <td class="px-4 py-2">
                                    {{ ret.period_start }} — {{ ret.period_end }}
                                </td>
                                <td class="px-4 py-2">{{ ret.net_payable }}</td>
                                <td class="px-4 py-2">{{ $datetime(ret.filed_at ?? "—") }}</td>
                            </tr>
                            <tr v-if="props.filedReturns.data.length === 0">
                                <td class="px-4 py-2 text-slate-500" colspan="3">
                                    {{ $t("tax_reports.empty_filed") }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <Pagination :links="props.filedReturns.links" class="mt-3" />
            </div>

            <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <h2 class="text-base font-semibold">{{ $t("tax_reports.exports") }}</h2>
                <div class="mt-3 overflow-x-auto rounded-xl border border-slate-200">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="bg-slate-50 text-start">
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("tax_reports.report") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("tax_reports.format") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("tax_reports.status") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("tax_reports.created_at") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500"></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="exp in props.exports.data"
                                :key="exp.id"
                                class="border-t border-slate-200"
                            >
                                <td class="px-4 py-2">
                                    {{ $t(`reports.title_${exp.report_id}`) }}
                                </td>
                                <td class="px-4 py-2">{{ exp.format }}</td>
                                <td class="px-4 py-2">
                                    <span
                                        class="rounded-full px-2.5 py-0.5 text-xs font-medium"
                                        :class="exportStatusBadgeClass(exp.status)"
                                    >
                                        {{ $t(`tax_reports.status_${exp.status}`) }}
                                    </span>
                                </td>
                                <td class="px-4 py-2">{{ $datetime(exp.created_at ?? "—") }}</td>
                                <td class="px-4 py-2 text-end">
                                    <a
                                        v-if="exp.status === 'ready'"
                                        :href="`/businesses/${props.business.id}/report-exports/${exp.id}/download`"
                                        class="font-semibold text-cyan-700 underline"
                                    >
                                        {{ $t("tax_reports.download") }}
                                    </a>
                                </td>
                            </tr>
                            <tr v-if="props.exports.data.length === 0">
                                <td class="px-4 py-2 text-slate-500" colspan="5">
                                    {{ $t("tax_reports.empty_exports") }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <Pagination :links="props.exports.links" class="mt-3" />
            </div>
        </div>
    </AppLayout>
</template>
