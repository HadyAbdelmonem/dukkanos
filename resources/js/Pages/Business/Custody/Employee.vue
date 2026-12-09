<script setup lang="ts">
// Custody & advances (F9.7): one employee's chronological
// statement — custody issues, settlements and returns,
// advance issues and repayments, and shortage charges —
// with a running balance, plus the open documents.
import AppLayout from "../../../Layouts/AppLayout.vue";
import EmptyState from "../../../components/ui/EmptyState.vue";
import Pagination from "../../../Components/Pagination.vue";
import PrintButton from "../../../Components/PrintButton.vue";

interface StatementRow {
    date: string;
    kind: string;
    document_number: string;
    description: string;
    amount: string;
    balance: string;
}

interface CustodyRow {
    id: number;
    document_number: string;
    amount: string;
    remaining: string;
    status: string;
    issued_date: string;
}

interface AdvanceRow {
    id: number;
    document_number: string;
    amount: string;
    remaining: string;
    status: string;
    issued_date: string;
}

const props = defineProps<{
    business: { id: number; name: string };
    employee: { id: number; name: string };
    custodyBalance: string;
    advanceBalance: string;
    shortageBalance: string;
    statement: {
        data: StatementRow[];
        links: { url: string | null; label: string; active: boolean }[];
    };
    filters?: { date_from: string | null; date_to: string | null };
    custodies: {
        data: CustodyRow[];
        links: { url: string | null; label: string; active: boolean }[];
    };
    advances: {
        data: AdvanceRow[];
        links: { url: string | null; label: string; active: boolean }[];
    };
    canManage: boolean;
}>();

const kindLabel = (kind: string): string => {
    if (kind === "custody_issue") return "custody.issue_custody";
    if (kind === "custody_settlement") return "custody.settle_custody";
    if (kind === "custody_return") return "custody.return_custody";
    if (kind === "advance_issue") return "custody.issue_advance";
    if (kind === "advance_repayment") return "custody.repay_advance";
    if (kind === "cash_session_shortage") return "custody.charge_shortage";
    return "custody.charge_shortage";
};

const statusLabel = (status: string): string => {
    if (status === "open") return "custody.open";
    if (status === "settled") return "custody.settled";
    if (status === "partially_repaid") return "custody.partially_repaid";
    return "custody.repaid";
};
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-3xl flex-col gap-6">
            <div
                class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3"
            >
                <h1 class="text-2xl font-bold">
                    {{ props.employee.name }}
                </h1>
                <div class="flex gap-2">
                    <PrintButton label-key="custody.print_statement" />
                    <a
                        :href="`/businesses/${props.business.id}/custody`"
                        class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium"
                    >
                        {{ $t("custody.title") }}
                    </a>
                </div>
            </div>

            <form
                method="get"
                class="flex flex-wrap items-end gap-3 rounded-xl border border-slate-200 bg-white px-4 py-4 print:hidden"
            >
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("custody.date_from") }}
                    <input
                        type="date"
                        name="date_from"
                        :value="props.filters?.date_from ?? ''"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </label>
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("custody.date_to") }}
                    <input
                        type="date"
                        name="date_to"
                        :value="props.filters?.date_to ?? ''"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </label>
                <button
                    type="submit"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                >
                    {{ $t("app.filter") }}
                </button>
                <a
                    :href="`/businesses/${props.business.id}/custody/employees/${props.employee.id}`"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                >
                    {{ $t("custody.clear_filters") }}
                </a>
            </form>

            <div class="grid grid-cols-3 gap-3">
                <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                    <p class="text-xs text-slate-500">
                        {{ $t("custody.custody_balance") }}
                    </p>
                    <p class="mt-1 text-lg font-bold">
                        {{ props.custodyBalance }}
                    </p>
                </div>
                <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                    <p class="text-xs text-slate-500">
                        {{ $t("custody.advance_balance") }}
                    </p>
                    <p class="mt-1 text-lg font-bold">
                        {{ props.advanceBalance }}
                    </p>
                </div>
                <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                    <p class="text-xs text-slate-500">
                        {{ $t("custody.shortage_balance") }}
                    </p>
                    <p class="mt-1 text-lg font-bold">
                        {{ props.shortageBalance }}
                    </p>
                </div>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white shadow-sm">
                <h2 class="border-b px-4 py-2 font-medium">
                    {{ $t("custody.statement") }}
                </h2>
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b text-start text-xs text-slate-500">
                            <th class="px-4 py-2 text-start">
                                {{ $t("custody.issued_date") }}
                            </th>
                            <th class="px-4 py-2 text-start">
                                {{ $t("custody.description") }}
                            </th>
                            <th class="px-4 py-2 text-start">
                                {{ $t("custody.document_number") }}
                            </th>
                            <th class="px-4 py-2 text-start">
                                {{ $t("custody.amount") }}
                            </th>
                            <th class="px-4 py-2 text-start">
                                {{ $t("custody.total_balance") }}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="(row, index) in props.statement.data"
                            :key="index"
                            class="border-b last:border-0"
                        >
                            <td class="px-4 py-2">{{ row.date }}</td>
                            <td class="px-4 py-2">
                                {{ $t(kindLabel(row.kind)) }}
                                <span v-if="row.description" class="text-slate-500">
                                    · {{ row.description }}
                                </span>
                            </td>
                            <td class="px-4 py-2">
                                {{ row.document_number }}
                            </td>
                            <td class="px-4 py-2">{{ row.amount }}</td>
                            <td class="px-4 py-2 font-medium">
                                {{ row.balance }}
                            </td>
                        </tr>
                    </tbody>
                </table>
                <EmptyState
                    v-if="props.statement.data.length === 0"
                    :title="$t('custody.no_employees')"
                />
                <Pagination :links="props.advances.links" class="px-4 py-3" />
                <Pagination :links="props.custodies.links" class="px-4 py-3" />
                <Pagination :links="props.statement.links" class="px-4 py-3" />
            </div>

            <div class="rounded-xl border border-slate-200 bg-white shadow-sm">
                <h2 class="border-b px-4 py-2 font-medium">
                    {{ $t("custody.custodies") }}
                </h2>
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b text-start text-xs text-slate-500">
                            <th class="px-4 py-2 text-start">
                                {{ $t("custody.document_number") }}
                            </th>
                            <th class="px-4 py-2 text-start">
                                {{ $t("custody.amount") }}
                            </th>
                            <th class="px-4 py-2 text-start">
                                {{ $t("custody.remaining") }}
                            </th>
                            <th class="px-4 py-2 text-start">
                                {{ $t("custody.status") }}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="custody in props.custodies.data"
                            :key="custody.id"
                            class="border-b last:border-0"
                        >
                            <td class="px-4 py-2">
                                <a
                                    :href="`/businesses/${props.business.id}/custody/${custody.id}`"
                                    class="text-sky-700 underline"
                                >
                                    {{ custody.document_number }}
                                </a>
                            </td>
                            <td class="px-4 py-2">{{ custody.amount }}</td>
                            <td class="px-4 py-2">{{ custody.remaining }}</td>
                            <td class="px-4 py-2">
                                {{ $t(statusLabel(custody.status)) }}
                            </td>
                        </tr>
                    </tbody>
                </table>
                <EmptyState
                    v-if="props.custodies.data.length === 0"
                    :title="$t('custody.no_employees')"
                />
            </div>

            <div class="rounded-xl border border-slate-200 bg-white shadow-sm">
                <h2 class="border-b px-4 py-2 font-medium">
                    {{ $t("custody.advances") }}
                </h2>
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b text-start text-xs text-slate-500">
                            <th class="px-4 py-2 text-start">
                                {{ $t("custody.document_number") }}
                            </th>
                            <th class="px-4 py-2 text-start">
                                {{ $t("custody.amount") }}
                            </th>
                            <th class="px-4 py-2 text-start">
                                {{ $t("custody.remaining") }}
                            </th>
                            <th class="px-4 py-2 text-start">
                                {{ $t("custody.status") }}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="advance in props.advances.data"
                            :key="advance.id"
                            class="border-b last:border-0"
                        >
                            <td class="px-4 py-2">
                                {{ advance.document_number }}
                            </td>
                            <td class="px-4 py-2">{{ advance.amount }}</td>
                            <td class="px-4 py-2">{{ advance.remaining }}</td>
                            <td class="px-4 py-2">
                                {{ $t(statusLabel(advance.status)) }}
                            </td>
                        </tr>
                    </tbody>
                </table>
                <EmptyState
                    v-if="props.advances.data.length === 0"
                    :title="$t('custody.no_employees')"
                />
            </div>

            <p class="text-xs text-slate-500">
                {{ $t("custody.carried_balance") }}
            </p>
        </div>
    </AppLayout>
</template>
