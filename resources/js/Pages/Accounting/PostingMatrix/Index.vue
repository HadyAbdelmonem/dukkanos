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
        <h1>{{ $t("accounting.posting_matrix") }}</h1>

        <table>
            <thead>
                <tr>
                    <th>{{ $t("accounting.journal_filter_source") }}</th>
                    <th>{{ $t("accounting.debit") }}</th>
                    <th>{{ $t("accounting.credit") }}</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="row in rows" :key="row.movement + (row.method ?? '')">
                    <td>
                        {{ row.name_ar }}
                        <span v-if="row.method">— {{ row.method }}</span>
                        <span v-if="row.method_pair">— {{ methods.join(" / ") }}</span>
                    </td>
                    <td>
                        <span v-if="row.method_pair"
                            >{{ $t("accounting.debit") }}: {{ methods.join(" / ") }}</span
                        >
                        <span v-else-if="row.debit_account">
                            {{ row.debit_account.code }} — {{ row.debit_account.name_ar }}
                        </span>
                        <span v-else>{{ row.debit_role }}</span>
                    </td>
                    <td>
                        <span v-if="row.method_pair"
                            >{{ $t("accounting.credit") }}: {{ methods.join(" / ") }}</span
                        >
                        <span v-else-if="row.credit_account">
                            {{ row.credit_account.code }} — {{ row.credit_account.name_ar }}
                        </span>
                        <span v-else>{{ row.credit_role }}</span>
                    </td>
                </tr>
            </tbody>
        </table>
    </AppLayout>
</template>
