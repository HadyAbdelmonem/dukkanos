<script setup lang="ts">
import { onUnmounted, ref } from "vue";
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
    filedReturns: FiledReturn[];
    exports: TaxExport[];
}>();

// Export (F10.4): the same flow as the report library —
// POST to the export store, then poll the status URL until
// the file is ready. Tax reports are gated on tax.manage
// by the export controller.
const exportFormat = ref("csv");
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
                    branch_id: null,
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
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ $t("tax_reports.title") }}</h1>
                <p class="mt-1 text-sm text-slate-500">{{ $t("tax_reports.subtitle") }}</p>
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
                <div class="mt-3 overflow-x-auto rounded-xl border border-slate-200">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="bg-slate-50 text-start">
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("tax_reports.report") }}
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
                                <td class="px-4 py-2 text-end">
                                    <button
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
                                v-for="ret in props.filedReturns"
                                :key="ret.id"
                                class="border-t border-slate-200"
                            >
                                <td class="px-4 py-2">
                                    {{ ret.period_start }} — {{ ret.period_end }}
                                </td>
                                <td class="px-4 py-2">{{ ret.net_payable }}</td>
                                <td class="px-4 py-2">{{ ret.filed_at ?? "—" }}</td>
                            </tr>
                            <tr v-if="props.filedReturns.length === 0">
                                <td class="px-4 py-2 text-slate-500" colspan="3">—</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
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
                                v-for="exp in props.exports"
                                :key="exp.id"
                                class="border-t border-slate-200"
                            >
                                <td class="px-4 py-2">
                                    {{ $t(`reports.title_${exp.report_id}`) }}
                                </td>
                                <td class="px-4 py-2">{{ exp.format }}</td>
                                <td class="px-4 py-2">{{ exp.status }}</td>
                                <td class="px-4 py-2">{{ exp.created_at ?? "—" }}</td>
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
                            <tr v-if="props.exports.length === 0">
                                <td class="px-4 py-2 text-slate-500" colspan="5">—</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
