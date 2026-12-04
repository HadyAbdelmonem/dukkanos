<script setup lang="ts">
import { ref } from "vue";
import { router } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";
import EstimateBadge from "../../../Components/EstimateBadge.vue";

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
        <h1>{{ $t("reconciliation.page_title") }}</h1>

        <form @submit.prevent="apply">
            <label>
                {{ $t("reconciliation.as_of") }}
                <input v-model="asOf" type="date" required />
            </label>
            <label>
                {{ $t("reconciliation.branch") }}
                <select v-model="branchId">
                    <option value="">{{ $t("reconciliation.all_branches") }}</option>
                    <option
                        v-for="branch in props.branches"
                        :key="branch.id"
                        :value="String(branch.id)"
                    >
                        {{ branch.name_ar }}
                    </option>
                </select>
            </label>
            <button type="submit">{{ $t("reconciliation.apply") }}</button>
        </form>

        <p>{{ props.note }}</p>

        <table>
            <thead>
                <tr>
                    <th>{{ $t("reconciliation.col_account") }}</th>
                    <th>{{ $t("reconciliation.col_sub_ledger") }}</th>
                    <th>{{ $t("reconciliation.col_gl") }}</th>
                    <th>{{ $t("reconciliation.col_variance") }}</th>
                    <th>{{ $t("reconciliation.col_status") }}</th>
                    <th>{{ $t("reconciliation.col_drill") }}</th>
                </tr>
            </thead>
            <tbody>
                <template v-for="row in props.rows" :key="row.key">
                    <tr>
                        <td>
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
                        <td>{{ row.sub_ledger ?? "—" }}</td>
                        <td>{{ row.gl ?? "—" }}</td>
                        <td>{{ row.variance ?? "—" }}</td>
                        <td>{{ $t("reconciliation.status_" + row.status) }}</td>
                        <td>
                            <a :href="row.url">{{ $t("reconciliation.col_drill") }}</a>
                        </td>
                    </tr>
                    <tr v-for="detail in row.details" :key="row.key + '-' + detail.id">
                        <td>— {{ detail.name }}</td>
                        <td>{{ detail.balance ?? $t("reconciliation.restricted_note") }}</td>
                        <td>—</td>
                        <td>—</td>
                        <td>—</td>
                        <td>—</td>
                    </tr>
                </template>
            </tbody>
            <tfoot>
                <tr>
                    <td>{{ $t("reconciliation.total_variance") }}</td>
                    <td>—</td>
                    <td>—</td>
                    <td>{{ props.total_variance }}</td>
                    <td>—</td>
                    <td>—</td>
                </tr>
            </tfoot>
        </table>

        <h2>{{ $t("reconciliation.exceptions_title") }}</h2>
        <p v-if="props.exceptions.length === 0">{{ $t("reconciliation.exceptions_empty") }}</p>
        <ul v-else>
            <li
                v-for="exception in props.exceptions"
                :key="exception.type + '-' + exception.source_type + '-' + exception.source_id"
            >
                {{ $t("reconciliation.exc_type_" + exception.type) }} — {{ exception.label }}
                <span v-if="exception.amount !== null">({{ exception.amount }})</span>
                <a :href="exception.url">{{ $t("reconciliation.col_drill") }}</a>
            </li>
        </ul>
    </AppLayout>
</template>
