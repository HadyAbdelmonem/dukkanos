<script setup lang="ts">
import AppLayout from "../../../Layouts/AppLayout.vue";

// Posting matrix (F4.8): the full table of
// Dr/Cr rules with the resolved accounts, for
// the accountant's review at the Phase 4 gate.
defineProps<{
    business: { id: number; name: string };
    rows: {
        movement: string;
        method: string | null;
        method_pair: boolean;
        name_ar: string;
        debit_role: string | null;
        credit_role: string | null;
        debit_account: { code: string; name_ar: string } | null;
        credit_account: { code: string; name_ar: string } | null;
    }[];
    methods: string[];
}>();
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ $t("accounting.posting_matrix") }}</h1>
            </div>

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
                            v-for="row in rows"
                            :key="row.movement + (row.method ?? '')"
                            class="border-b border-slate-100 last:border-0"
                        >
                            <td class="px-4 py-2">
                                {{ row.name_ar }}
                                <span v-if="row.method">— {{ row.method }}</span>
                                <span v-if="row.method_pair">— {{ methods.join(" / ") }}</span>
                            </td>
                            <td class="px-4 py-2">
                                <span v-if="row.method_pair"
                                    >{{ $t("accounting.debit") }}: {{ methods.join(" / ") }}</span
                                >
                                <span v-else-if="row.debit_account">
                                    {{ row.debit_account.code }} — {{ row.debit_account.name_ar }}
                                </span>
                                <span v-else>{{ row.debit_role }}</span>
                            </td>
                            <td class="px-4 py-2">
                                <span v-if="row.method_pair"
                                    >{{ $t("accounting.credit") }}: {{ methods.join(" / ") }}</span
                                >
                                <span v-else-if="row.credit_account">
                                    {{ row.credit_account.code }} —
                                    {{ row.credit_account.name_ar }}
                                </span>
                                <span v-else>{{ row.credit_role }}</span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </AppLayout>
</template>
