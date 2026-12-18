<script setup lang="ts">
import { router } from "@inertiajs/vue3";
import WhatsAppButton from "../../../Components/WhatsAppButton.vue";
import { reactive } from "vue";
import { formatCalendarDate, money } from "../../../utils/format";
import DateField from "../../../Components/DateField.vue";
import AppLayout from "../../../Layouts/AppLayout.vue";
import EmptyState from "../../../components/ui/EmptyState.vue";

// The party statement (F5.9, E5.12): the
// opening balance, the charges and the
// payments in date order, each with a
// running balance. The page is
// print-optimized: the browser's Print →
// Save as PDF is the export path (no PDF
// library is installed yet — see the plan).
interface StatementLine {
    date: string;
    type: string;
    number: string | null;
    debit: string;
    credit: string;
    currency: string;
    running_balance: string;
}

const props = defineProps<{
    business: { id: number; name: string };
    partyType: string;
    partyId: number;
    from: string;
    to: string;
    statement: {
        party: { name: string; code: string; opening_balance: string };
        opening_balance: string;
        lines: StatementLine[];
        closing_balance: string;
        currency_balances: {
            currency: string;
            charges: string;
            payments: string;
            closing: string;
        }[];
    };
    whatsappUrl: string | null;
}>();

function printStatement(): void {
    window.print();
}

// Period picker (Batch B): the backend already supports from/to.
const period = reactive({ from: props.from, to: props.to });

function applyPeriod(): void {
    router.get(
        `/businesses/${props.business.id}/parties/${props.partyType}/${props.partyId}/statement`,
        period,
        { preserveState: true, preserveScroll: true, replace: true },
    );
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-3xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <h1 class="text-2xl font-bold">{{ $t("statements.statement") }}</h1>
                <p class="mt-1 text-sm text-slate-500">
                    {{ props.statement.party.name }} ({{ props.statement.party.code }})
                </p>
                <p class="mt-1 text-sm text-slate-500">
                    <bdi>{{ formatCalendarDate(props.from) }}</bdi> ·
                    <bdi>{{ formatCalendarDate(props.to) }}</bdi>
                </p>
                <form
                    class="no-print mt-3 grid grid-cols-1 items-end gap-3 sm:grid-cols-3"
                    @submit.prevent="applyPeriod"
                >
                    <label class="block text-sm font-medium text-slate-700">
                        {{ $t("statements.from") }}
                        <DateField
                            v-model="period.from"
                            name="from"
                            :aria-label="$t('statements.from')"
                        />
                    </label>
                    <label class="block text-sm font-medium text-slate-700">
                        {{ $t("statements.to") }}
                        <DateField
                            v-model="period.to"
                            name="to"
                            :aria-label="$t('statements.to')"
                        />
                    </label>
                    <button
                        type="submit"
                        class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    >
                        {{ $t("app.actions.apply") }}
                    </button>
                </form>
                <button
                    type="button"
                    class="no-print mt-3 rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                    @click="printStatement"
                >
                    {{ $t("statements.print") }}
                </button>
                <a
                    v-if="props.whatsappUrl !== null"
                    :href="props.whatsappUrl"
                    target="_blank"
                    class="no-print mt-3 inline-block rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                >
                    {{ $t("statements.share_whatsapp") }}
                </a>
                <WhatsAppButton
                    :business-id="props.business.id"
                    type="statement"
                    :id="props.partyId"
            :party-type="props.partyType"
            :party-id="props.partyId"
                />
                <a
                    :href="`/businesses/${props.business.id}/parties/${props.partyType}/${props.partyId}/statement/pdf?from=${props.from}&to=${props.to}`"
                    target="_blank"
                    class="no-print mt-3 inline-block rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                >
                    {{ $t("statements.statement_pdf") }}
                </a>
            </div>

            <EmptyState
                v-if="props.statement.lines.length === 0"
                :title="$t('statements.no_statement_lines')"
                message=""
            />

            <div v-else class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
                <table class="w-full border-collapse text-sm">
                    <thead>
                        <tr class="bg-slate-50 text-start">
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("app.date") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("statements.document") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("statements.currency") }}
                            </th>
                            <th class="px-4 py-2 text-end font-medium text-slate-500">
                                {{ $t("app.debit") }}
                            </th>
                            <th class="px-4 py-2 text-end font-medium text-slate-500">
                                {{ $t("app.credit") }}
                            </th>
                            <th class="px-4 py-2 text-end font-medium text-slate-500">
                                {{ $t("statements.running_balance") }}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="(line, index) in props.statement.lines"
                            :key="index"
                            class="border-t border-slate-200"
                        >
                            <td class="px-4 py-2">{{ formatCalendarDate(line.date) }}</td>
                            <td class="px-4 py-2">
                                {{ line.number ?? $t(`statements.${line.type}`) }}
                                <span
                                    v-if="
                                        line.number &&
                                        [
                                            'document_cancelled',
                                            'refund',
                                            'sales_return',
                                            'payment_reversal',
                                        ].includes(line.type)
                                    "
                                    class="block text-xs text-slate-600"
                                >
                                    {{ $t(`statements.${line.type}`) }}
                                </span>
                            </td>
                            <td class="px-4 py-2">{{ line.currency }}</td>
                            <td class="px-4 py-2 text-end">{{ money(line.debit, null) }}</td>
                            <td class="px-4 py-2 text-end">{{ money(line.credit, null) }}</td>
                            <td class="px-4 py-2 text-end font-semibold">
                                {{ money(line.running_balance, null) }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <p class="text-sm font-semibold">
                {{ $t("statements.closing_balance") }}:
                {{ money(props.statement.closing_balance, null) }}
            </p>

            <div v-if="props.statement.currency_balances.length > 1" class="mt-4">
                <h2 class="mb-2 text-sm font-semibold">
                    {{ $t("statements.currency_balances") }}
                </h2>
                <div class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
                    <table class="w-full border-collapse text-sm">
                        <thead>
                            <tr class="bg-slate-50 text-start">
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("statements.currency") }}
                                </th>
                                <th class="px-4 py-2 text-end font-medium text-slate-500">
                                    {{ $t("statements.charges") }}
                                </th>
                                <th class="px-4 py-2 text-end font-medium text-slate-500">
                                    {{ $t("statements.payments") }}
                                </th>
                                <th class="px-4 py-2 text-end font-medium text-slate-500">
                                    {{ $t("statements.closing") }}
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="row in props.statement.currency_balances"
                                :key="row.currency"
                                class="border-t border-slate-200"
                            >
                                <td class="px-4 py-2">{{ row.currency }}</td>
                                <td class="px-4 py-2 text-end">{{ money(row.charges, null) }}</td>
                                <td class="px-4 py-2 text-end">{{ money(row.payments, null) }}</td>
                                <td class="px-4 py-2 text-end font-semibold">
                                    {{ money(row.closing, null) }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </AppLayout>
</template>

<style>
/* F12.2: printing the statement prints the statement only — the
   app header/footer and the print button are hidden, A4 page. */
@media print {
    header,
    footer,
    .no-print {
        display: none !important;
    }

    @page {
        size: A4;
        margin: 12mm;
    }
}
</style>
