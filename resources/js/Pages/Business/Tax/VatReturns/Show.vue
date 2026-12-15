<script setup lang="ts">
import { useForm, usePage } from "@inertiajs/vue3";
import { computed } from "vue";
import { trans } from "laravel-vue-i18n";
import PrintButton from "../../../../Components/PrintButton.vue";
import AppLayout from "../../../../Layouts/AppLayout.vue";

interface RateRow {
    rate: string | null;
    label: "taxed" | "exempt" | "no_rate";
    net: string;
    tax: string;
}

interface DocumentRow {
    id: number;
    document_number: string;
    date: string;
    net: string;
    tax: string;
}

interface VatReturn {
    id: number | null;
    status: "draft" | "filed";
    filed_at: string | null;
    period_start: string;
    period_end: string;
    due_date: string;
    vat_enabled: boolean;
    output: {
        total: string;
        by_source: Record<string, string>;
        by_rate: RateRow[];
        documents: Record<string, DocumentRow[]>;
    };
    input: {
        total: string;
        by_source: Record<string, string>;
        by_rate: RateRow[];
        documents: Record<string, DocumentRow[]>;
    };
    carried_forward_in: string;
    carried_forward_out: string;
    net_payable: string;
    gl: { output: string; input: string };
    differences: { output: string; input: string };
    reconciled: boolean;
    unmatched_gl_lines: {
        entry_id: number;
        document_number: string;
        date: string;
        source_type: string;
        source_label?: string;
        account: string;
        debit: string;
        credit: string;
    }[];
}

const props = defineProps<{
    business: { id: number; name: string };
    vatEnabled: boolean;
    return: VatReturn;
}>();

const fileForm = useForm({ period_start: props.return.period_start });
const page = usePage<{ permissions?: string[] }>();
const canManage = computed(
    () => page.props.permissions === undefined || page.props.permissions.includes("tax.manage"),
);

function fileReturn() {
    if (!confirm(trans("vat_returns.file_confirm"))) {
        return;
    }
    fileForm.post(`/businesses/${props.business.id}/vat-returns/file`);
}

const sourceKeys = [
    "sales_invoices",
    "sales_returns",
    "sales_cancellations",
    "purchase_invoices",
    "purchase_returns",
    "purchase_cancellations",
    "expenses",
    "expense_cancellations",
] as const;

function documentsFor(key: (typeof sourceKeys)[number]): DocumentRow[] {
    return props.return.output.documents[key] ?? props.return.input.documents[key] ?? [];
}

function documentUrl(key: (typeof sourceKeys)[number], id: number): string {
    const base = `/businesses/${props.business.id}`;
    if (key === "sales_invoices" || key === "sales_cancellations") {
        return `${base}/sales/invoices/${id}`;
    }
    if (key === "sales_returns") {
        return `${base}/sales/returns/${id}`;
    }
    if (key === "purchase_invoices" || key === "purchase_cancellations") {
        return `${base}/purchasing/invoices/${id}`;
    }
    if (key === "purchase_returns") {
        return `${base}/purchasing/returns/${id}`;
    }
    return `${base}/expenses/${id}`;
}

function sourceTotal(key: (typeof sourceKeys)[number]): string {
    return props.return.output.by_source[key] ?? props.return.input.by_source[key] ?? "0.0000";
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h1 class="text-2xl font-bold">{{ $t("vat_returns.title") }}</h1>
                        <p class="mt-1 text-sm text-slate-500">{{ $t("vat_returns.subtitle") }}</p>
                    </div>
                    <PrintButton />
                </div>
            </div>

            <div
                v-if="!vatEnabled"
                class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800"
            >
                {{ $t("vat_returns.vat_disabled") }}
                <a
                    :href="`/businesses/${props.business.id}/catalog/tax`"
                    class="mt-2 inline-block font-semibold underline"
                >
                    {{ $t("vat_returns.vat_disabled_link") }}
                </a>
            </div>

            <template v-else>
                <div class="grid grid-cols-2 gap-4 md:grid-cols-4">
                    <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                        <div class="text-sm text-slate-500">{{ $t("vat_returns.period") }}</div>
                        <div class="font-semibold">
                            {{ $date(props.return.period_start) }} —
                            {{ $date(props.return.period_end) }}
                        </div>
                        <div class="text-sm text-slate-500">
                            {{ $t("vat_returns.due_date") }}: {{ $date(props.return.due_date) }}
                        </div>
                    </div>
                    <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                        <div class="text-sm text-slate-500">{{ $t("vat_returns.status") }}</div>
                        <span
                            class="mt-1 inline-block rounded-full px-2.5 py-0.5 text-xs font-medium"
                            :class="
                                props.return.status === 'filed'
                                    ? 'bg-emerald-100 text-emerald-800'
                                    : 'bg-amber-100 text-amber-800'
                            "
                        >
                            {{ $t(`vat_returns.${props.return.status}`) }}
                        </span>
                        <div v-if="props.return.filed_at" class="text-sm text-slate-500">
                            {{ $t("vat_returns.filed_at") }}: {{ $datetime(props.return.filed_at) }}
                        </div>
                    </div>
                    <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                        <div class="text-sm text-slate-500">{{ $t("vat_returns.output_vat") }}</div>
                        <div class="font-semibold">{{ props.return.output.total }}</div>
                        <div class="text-sm text-slate-500">
                            {{ $t("vat_returns.gl_output") }}: {{ props.return.gl.output }}
                        </div>
                    </div>
                    <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                        <div class="text-sm text-slate-500">{{ $t("vat_returns.input_vat") }}</div>
                        <div class="font-semibold">{{ props.return.input.total }}</div>
                        <div class="text-sm text-slate-500">
                            {{ $t("vat_returns.gl_input") }}: {{ props.return.gl.input }}
                        </div>
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-4 md:grid-cols-3">
                    <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                        <div class="text-sm text-slate-500">
                            {{ $t("vat_returns.carried_forward_in") }}
                        </div>
                        <div class="font-semibold">{{ props.return.carried_forward_in }}</div>
                    </div>
                    <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                        <div class="text-sm text-slate-500">
                            {{ $t("vat_returns.carried_forward_out") }}
                        </div>
                        <div class="font-semibold">{{ props.return.carried_forward_out }}</div>
                    </div>
                    <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                        <div class="text-sm text-slate-500">
                            {{ $t("vat_returns.net_payable") }}
                        </div>
                        <div class="text-xl font-bold">{{ props.return.net_payable }}</div>
                    </div>
                </div>

                <div
                    class="rounded-xl border px-4 py-4"
                    :class="
                        props.return.reconciled
                            ? 'border-emerald-200 bg-emerald-50'
                            : 'border-red-200 bg-red-50'
                    "
                >
                    <div class="font-semibold">
                        {{
                            props.return.reconciled
                                ? $t("vat_returns.reconciled")
                                : $t("vat_returns.not_reconciled")
                        }}
                    </div>
                    <div class="text-sm">
                        {{ $t("vat_returns.difference") }} — {{ $t("vat_returns.output_vat") }}:
                        {{ props.return.differences.output }}, {{ $t("vat_returns.input_vat") }}:
                        {{ props.return.differences.input }}
                    </div>
                </div>

                <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                    <h2 class="text-base font-semibold">
                        {{ $t("vat_returns.by_rate") }} — {{ $t("vat_returns.output_vat") }}
                    </h2>
                    <div class="mt-3 overflow-x-auto rounded-xl border border-slate-200">
                        <table class="w-full text-sm">
                            <thead>
                                <tr class="bg-slate-50 text-start">
                                    <th class="px-4 py-2 text-start font-medium text-slate-500">
                                        {{ trans("vat_returns.rate_taxed") }}
                                    </th>
                                    <th class="px-4 py-2 text-start font-medium text-slate-500">
                                        {{ $t("vat_returns.net") }}
                                    </th>
                                    <th class="px-4 py-2 text-start font-medium text-slate-500">
                                        {{ $t("vat_returns.tax") }}
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="row in props.return.output.by_rate"
                                    :key="`${row.rate}-${row.label}`"
                                    class="border-t border-slate-200"
                                >
                                    <td class="px-4 py-2">
                                        {{
                                            row.rate === null
                                                ? $t("vat_returns.rate_no_rate")
                                                : `${row.rate}% (${$t(`vat_returns.rate_${row.label}`)})`
                                        }}
                                    </td>
                                    <td class="px-4 py-2">{{ row.net }}</td>
                                    <td class="px-4 py-2">{{ row.tax }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                    <h2 class="text-base font-semibold">
                        {{ $t("vat_returns.by_rate") }} — {{ $t("vat_returns.input_vat") }}
                    </h2>
                    <div class="mt-3 overflow-x-auto rounded-xl border border-slate-200">
                        <table class="w-full text-sm">
                            <thead>
                                <tr class="bg-slate-50 text-start">
                                    <th class="px-4 py-2 text-start font-medium text-slate-500">
                                        {{ trans("vat_returns.rate_taxed") }}
                                    </th>
                                    <th class="px-4 py-2 text-start font-medium text-slate-500">
                                        {{ $t("vat_returns.net") }}
                                    </th>
                                    <th class="px-4 py-2 text-start font-medium text-slate-500">
                                        {{ $t("vat_returns.tax") }}
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="row in props.return.input.by_rate"
                                    :key="`${row.rate}-${row.label}`"
                                    class="border-t border-slate-200"
                                >
                                    <td class="px-4 py-2">
                                        {{
                                            row.rate === null
                                                ? $t("vat_returns.rate_no_rate")
                                                : `${row.rate}% (${$t(`vat_returns.rate_${row.label}`)})`
                                        }}
                                    </td>
                                    <td class="px-4 py-2">{{ row.net }}</td>
                                    <td class="px-4 py-2">{{ row.tax }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div
                    v-for="key in sourceKeys"
                    :key="key"
                    class="rounded-xl border border-slate-200 bg-white px-4 py-4"
                >
                    <h2 class="text-base font-semibold">
                        {{ $t(`vat_returns.${key}`) }} — {{ sourceTotal(key) }}
                    </h2>
                    <div
                        v-if="documentsFor(key).length > 0"
                        class="mt-3 overflow-x-auto rounded-xl border border-slate-200"
                    >
                        <table class="w-full text-sm">
                            <thead>
                                <tr class="bg-slate-50 text-start">
                                    <th class="px-4 py-2 text-start font-medium text-slate-500">
                                        {{ $t("vat_returns.document_number") }}
                                    </th>
                                    <th class="px-4 py-2 text-start font-medium text-slate-500">
                                        {{ $t("vat_returns.date") }}
                                    </th>
                                    <th class="px-4 py-2 text-start font-medium text-slate-500">
                                        {{ $t("vat_returns.net") }}
                                    </th>
                                    <th class="px-4 py-2 text-start font-medium text-slate-500">
                                        {{ $t("vat_returns.tax") }}
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="doc in documentsFor(key)"
                                    :key="doc.id"
                                    class="border-t border-slate-200"
                                >
                                    <td class="px-4 py-2">
                                        <a
                                            :href="documentUrl(key, doc.id)"
                                            class="font-medium text-cyan-700 hover:underline"
                                        >
                                            {{ doc.document_number }}
                                        </a>
                                    </td>
                                    <td class="px-4 py-2">{{ $date(doc.date) }}</td>
                                    <td class="px-4 py-2">{{ doc.net }}</td>
                                    <td class="px-4 py-2">{{ doc.tax }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <p v-else class="mt-3 text-sm text-slate-500">—</p>
                </div>

                <div
                    v-if="props.return.unmatched_gl_lines.length > 0"
                    class="rounded-xl border border-red-200 bg-red-50 px-4 py-4"
                >
                    <h2 class="text-base font-semibold">
                        {{ $t("vat_returns.unmatched_gl_lines") }}
                    </h2>
                    <p class="mb-2 text-sm">{{ $t("vat_returns.unmatched_gl_lines_hint") }}</p>
                    <div class="mt-3 overflow-x-auto rounded-xl border border-slate-200">
                        <table class="w-full text-sm">
                            <thead>
                                <tr class="bg-slate-50 text-start">
                                    <th class="px-4 py-2 text-start font-medium text-slate-500">
                                        {{ $t("vat_returns.document_number") }}
                                    </th>
                                    <th class="px-4 py-2 text-start font-medium text-slate-500">
                                        {{ $t("vat_returns.date") }}
                                    </th>
                                    <th class="px-4 py-2 text-start font-medium text-slate-500">
                                        {{ $t("vat_returns.source_type") }}
                                    </th>
                                    <th class="px-4 py-2 text-start font-medium text-slate-500">
                                        {{ $t("vat_returns.account") }}
                                    </th>
                                    <th class="px-4 py-2 text-start font-medium text-slate-500">
                                        {{ $t("vat_returns.debit") }}
                                    </th>
                                    <th class="px-4 py-2 text-start font-medium text-slate-500">
                                        {{ $t("vat_returns.credit") }}
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="line in props.return.unmatched_gl_lines"
                                    :key="line.entry_id"
                                    class="border-t border-slate-200"
                                >
                                    <td class="px-4 py-2">
                                        <a
                                            :href="`/businesses/${props.business.id}/accounting/journals/${line.entry_id}`"
                                            class="font-medium text-cyan-700 hover:underline"
                                        >
                                            {{ line.document_number }}
                                        </a>
                                    </td>
                                    <td class="px-4 py-2">{{ $date(line.date) }}</td>
                                    <td class="px-4 py-2">
                                        {{ line.source_label ?? $t("vat_returns.source_unknown") }}
                                    </td>
                                    <td class="px-4 py-2">{{ line.account }}</td>
                                    <td class="px-4 py-2">{{ line.debit }}</td>
                                    <td class="px-4 py-2">{{ line.credit }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div
                    v-if="canManage && props.return.status === 'draft'"
                    class="rounded-xl border border-slate-200 bg-white px-4 py-4"
                >
                    <p class="mb-3 text-sm text-slate-600">{{ $t("vat_returns.file_confirm") }}</p>
                    <button
                        type="button"
                        class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                        :disabled="fileForm.processing"
                        @click="fileReturn"
                    >
                        {{ $t("vat_returns.file") }}
                    </button>
                </div>
            </template>
        </div>
    </AppLayout>
</template>
