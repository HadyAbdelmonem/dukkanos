<script setup lang="ts">
import { computed, ref } from "vue";
import AppLayout from "../../../Layouts/AppLayout.vue";
import PrintButton from "../../../Components/PrintButton.vue";

// Posting matrix (F4.8): the full table of
// Dr/Cr rules with the resolved accounts, for
// the accountant's review at the Phase 4 gate.
const props = defineProps<{
    business: { id: number; name: string };
    rows: {
        movement: string;
        method: string | null;
        method_pair: boolean;
        name_ar: string;
        debit_role: string | null;
        credit_role: string | null;
        debit_role_name: string | null;
        credit_role_name: string | null;
        debit_account: { code: string; name_ar: string } | null;
        credit_account: { code: string; name_ar: string } | null;
    }[];
    methods: string[];
}>();

const search = ref("");
const methodFilter = ref("");

const filtered = computed(() => {
    const needle = search.value.trim().toLowerCase();
    return props.rows.filter((row) => {
        if (methodFilter.value !== "" && row.method !== methodFilter.value) {
            return false;
        }
        if (needle === "") {
            return true;
        }
        const haystack = [
            row.name_ar,
            row.debit_role_name ?? "",
            row.credit_role_name ?? "",
            row.debit_account?.name_ar ?? "",
            row.credit_account?.name_ar ?? "",
            row.debit_account?.code ?? "",
            row.credit_account?.code ?? "",
        ]
            .join(" ")
            .toLowerCase();
        return haystack.includes(needle);
    });
});
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-6">
            <div
                class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3"
            >
                <h1 class="text-2xl font-bold">{{ $t("accounting.posting_matrix") }}</h1>
                <PrintButton />
            </div>

            <div
                class="flex flex-wrap items-end gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3 print:hidden"
            >
                <label class="flex min-w-52 flex-1 flex-col gap-1 text-sm">
                    {{ $t("accounting.matrix_search") }}
                    <input
                        v-model="search"
                        type="search"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </label>
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("accounting.journal_filter_source") }}
                    <select
                        v-model="methodFilter"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option value="">{{ $t("accounting.matrix_all_methods") }}</option>
                        <option v-for="method in props.methods" :key="method" :value="method">
                            {{ $t(`accounting.method_${method}`) }}
                        </option>
                        <option value="credit">{{ $t("accounting.method_credit") }}</option>
                    </select>
                </label>
            </div>

            <p
                v-if="filtered.length === 0"
                class="rounded-xl border border-slate-200 bg-white px-4 py-6 text-center text-sm text-slate-500"
            >
                {{ $t("accounting.matrix_no_results") }}
            </p>

            <div class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="bg-slate-50 text-start">
                            <th
                                class="border-b border-slate-200 px-4 py-2 text-start font-medium text-slate-500"
                            >
                                {{ $t("accounting.journal_filter_source") }}
                            </th>
                            <th
                                class="border-b border-slate-200 px-4 py-2 text-start font-medium text-slate-500"
                            >
                                {{ $t("accounting.debit") }}
                            </th>
                            <th
                                class="border-b border-slate-200 px-4 py-2 text-start font-medium text-slate-500"
                            >
                                {{ $t("accounting.credit") }}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="row in filtered"
                            :key="row.movement + (row.method ?? '')"
                            class="border-b border-slate-100 last:border-0"
                        >
                            <td class="px-4 py-2">
                                {{ row.name_ar }}
                                <span v-if="row.method">
                                    — {{ $t(`accounting.method_${row.method}`) }}
                                </span>
                                <span v-if="row.method_pair">
                                    —
                                    {{
                                        methods
                                            .map((method) => $t(`accounting.method_${method}`))
                                            .join(" / ")
                                    }}
                                </span>
                            </td>
                            <td class="px-4 py-2">
                                <span v-if="row.method_pair">
                                    {{ $t("accounting.debit") }}:
                                    {{
                                        methods
                                            .map((method) => $t(`accounting.method_${method}`))
                                            .join(" / ")
                                    }}
                                </span>
                                <span v-else-if="row.debit_account">
                                    {{ row.debit_account.code }} — {{ row.debit_account.name_ar }}
                                    <span class="text-slate-500">({{ row.debit_role_name }})</span>
                                </span>
                                <span
                                    v-else
                                    class="rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-800"
                                >
                                    {{ $t("accounting.mapping_unmapped") }} —
                                    {{ row.debit_role_name }}
                                </span>
                            </td>
                            <td class="px-4 py-2">
                                <span v-if="row.method_pair">
                                    {{ $t("accounting.credit") }}:
                                    {{
                                        methods
                                            .map((method) => $t(`accounting.method_${method}`))
                                            .join(" / ")
                                    }}
                                </span>
                                <span v-else-if="row.credit_account">
                                    {{ row.credit_account.code }} —
                                    {{ row.credit_account.name_ar }}
                                    <span class="text-slate-500">({{ row.credit_role_name }})</span>
                                </span>
                                <span
                                    v-else
                                    class="rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-800"
                                >
                                    {{ $t("accounting.mapping_unmapped") }} —
                                    {{ row.credit_role_name }}
                                </span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </AppLayout>
</template>
