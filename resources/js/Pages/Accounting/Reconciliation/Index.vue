<script setup lang="ts">
import { ref } from "vue";
import { router } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";
import EmptyState from "../../../components/ui/EmptyState.vue";
import EstimateBadge from "../../../Components/EstimateBadge.vue";
import PrintButton from "../../../Components/PrintButton.vue";

// Reconciliation center (F11.3): the live sub-ledger vs
// GL tie-out by as-of day and branch, plus the exception
// checks. Read-only — corrections go through reversal or
// adjustment documents, never through this page.
type RowDetail = {
    id: number;
    name: string;
    balance: string | null;
    restricted: boolean;
};

type Row = {
    key: string;
    label: string;
    sub_ledger: string | null;
    gl: string | null;
    variance: string | null;
    status: string;
    url: string;
    current_only: boolean;
    restricted: boolean;
    details: RowDetail[];
};

type Exception = {
    type: string;
    severity: string;
    label: string;
    amount: string | null;
    source_type: string;
    source_id: number;
    url: string;
};

const props = defineProps<{
    business: { id: number; name: string };
    as_of: string;
    branch_id: number | null;
    branches: { id: number; name_ar: string }[];
    rows: Row[];
    total_variance: string;
    exceptions: Exception[];
    note: string;
}>();

const asOf = ref(props.as_of);
const branchId = ref(props.branch_id ? String(props.branch_id) : "");

function apply(): void {
    router.get(
        `/businesses/${props.business.id}/accounting/reconciliation`,
        { as_of: asOf.value, branch_id: branchId.value === "" ? null : Number(branchId.value) },
        { preserveScroll: true },
    );
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-6xl flex-col gap-6">
            <div
                class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3"
            >
                <h1 class="text-2xl font-bold">{{ $t("reconciliation.page_title") }}</h1>
                <PrintButton />
            </div>

            <form
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-3"
                novalidate
                @submit.prevent="apply"
            >
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label for="as_of" class="block text-sm font-medium text-slate-700">
                            {{ $t("reconciliation.as_of") }}
                        </label>
                        <input
                            id="as_of"
                            v-model="asOf"
                            type="date"
                            required
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </div>
                    <div>
                        <label for="branch_id" class="block text-sm font-medium text-slate-700">
                            {{ $t("reconciliation.branch") }}
                        </label>
                        <select
                            id="branch_id"
                            v-model="branchId"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option value="">{{ $t("reconciliation.all_branches") }}</option>
                            <option
                                v-for="branch in props.branches"
                                :key="branch.id"
                                :value="String(branch.id)"
                            >
                                {{ branch.name_ar }}
                            </option>
                        </select>
                    </div>
                </div>
                <button
                    type="submit"
                    class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                >
                    {{ $t("reconciliation.apply") }}
                </button>
            </form>

            <p class="text-sm text-slate-500">{{ props.note }}</p>

            <div class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="bg-slate-50 text-start">
                            <th
                                class="border-b border-slate-200 px-4 py-2 text-start font-medium text-slate-500"
                            >
                                {{ $t("reconciliation.col_account") }}
                            </th>
                            <th
                                class="border-b border-slate-200 px-4 py-2 text-start font-medium text-slate-500"
                            >
                                {{ $t("reconciliation.col_sub_ledger") }}
                            </th>
                            <th
                                class="border-b border-slate-200 px-4 py-2 text-start font-medium text-slate-500"
                            >
                                {{ $t("reconciliation.col_gl") }}
                            </th>
                            <th
                                class="border-b border-slate-200 px-4 py-2 text-start font-medium text-slate-500"
                            >
                                {{ $t("reconciliation.col_variance") }}
                            </th>
                            <th
                                class="border-b border-slate-200 px-4 py-2 text-start font-medium text-slate-500"
                            >
                                {{ $t("reconciliation.col_status") }}
                            </th>
                            <th
                                class="border-b border-slate-200 px-4 py-2 text-start font-medium text-slate-500"
                            >
                                {{ $t("reconciliation.col_drill") }}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <template v-for="row in props.rows" :key="row.key">
                            <tr class="border-b border-slate-100">
                                <td class="px-4 py-2">
                                    {{ row.label }}
                                    <span v-if="row.current_only"
                                        >({{ $t("reconciliation.status_current_only") }})</span
                                    >
                                    <EstimateBadge
                                        v-if="row.current_only"
                                        :reason="$t('estimates.current_only')"
                                    />
                                    <span v-if="row.restricted"
                                        >({{ $t("reconciliation.status_restricted") }})</span
                                    >
                                </td>
                                <td class="px-4 py-2">{{ row.sub_ledger ?? "—" }}</td>
                                <td class="px-4 py-2">{{ row.gl ?? "—" }}</td>
                                <td class="px-4 py-2">{{ row.variance ?? "—" }}</td>
                                <td class="px-4 py-2">
                                    <span
                                        class="rounded-full px-2 py-0.5 text-xs font-medium"
                                        :class="
                                            row.status === 'matched'
                                                ? 'bg-emerald-100 text-emerald-800'
                                                : row.status === 'difference'
                                                  ? 'bg-red-100 text-red-800'
                                                  : 'bg-slate-100 text-slate-700'
                                        "
                                    >
                                        {{ $t("reconciliation.status_" + row.status) }}
                                    </span>
                                </td>
                                <td class="px-4 py-2">
                                    <a
                                        :href="row.url"
                                        class="font-medium text-slate-900 hover:underline"
                                    >
                                        {{ $t("reconciliation.col_drill") }}
                                    </a>
                                </td>
                            </tr>
                            <tr
                                v-for="detail in row.details"
                                :key="row.key + '-' + detail.id"
                                class="border-b border-slate-100 last:border-0"
                            >
                                <td class="px-4 py-2 text-slate-500">— {{ detail.name }}</td>
                                <td class="px-4 py-2">
                                    {{ detail.balance ?? $t("reconciliation.restricted_note") }}
                                </td>
                                <td class="px-4 py-2 text-slate-500">—</td>
                                <td class="px-4 py-2 text-slate-500">—</td>
                                <td class="px-4 py-2 text-slate-500">—</td>
                                <td class="px-4 py-2 text-slate-500">—</td>
                            </tr>
                        </template>
                    </tbody>
                    <tfoot>
                        <tr class="border-t border-slate-200 bg-slate-50 font-medium">
                            <td class="px-4 py-2">
                                {{ $t("reconciliation.total_variance") }}
                            </td>
                            <td class="px-4 py-2">—</td>
                            <td class="px-4 py-2">—</td>
                            <td class="px-4 py-2">{{ props.total_variance }}</td>
                            <td class="px-4 py-2">—</td>
                            <td class="px-4 py-2">—</td>
                        </tr>
                    </tfoot>
                </table>
            </div>

            <section
                class="flex flex-col gap-3 rounded-xl border border-slate-200 bg-white px-4 py-4"
            >
                <h2 class="text-base font-semibold">
                    {{ $t("reconciliation.exceptions_title") }}
                </h2>
                <EmptyState
                    v-if="props.exceptions.length === 0"
                    :title="$t('reconciliation.exceptions_empty')"
                />
                <ul v-else class="flex flex-col gap-2">
                    <li
                        v-for="exception in props.exceptions"
                        :key="
                            exception.type + '-' + exception.source_type + '-' + exception.source_id
                        "
                        class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm"
                    >
                        <span>
                            <span
                                class="me-2 rounded-full px-2 py-0.5 text-xs font-medium"
                                :class="
                                    exception.severity === 'error'
                                        ? 'bg-red-100 text-red-800'
                                        : 'bg-amber-100 text-amber-800'
                                "
                            >
                                {{ $t("reconciliation.severity") }}:
                                {{ $t("reconciliation.severity_" + exception.severity) }}
                            </span>
                            {{ $t("reconciliation.exc_type_" + exception.type) }} —
                            {{ exception.label }}
                            <span v-if="exception.amount !== null">({{ exception.amount }})</span>
                        </span>
                        <a :href="exception.url" class="font-medium text-slate-900 hover:underline">
                            {{ $t("reconciliation.col_drill") }}
                        </a>
                    </li>
                </ul>
            </section>
        </div>
    </AppLayout>
</template>
