<script setup lang="ts">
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
    };
}>();

function printStatement(): void {
    window.print();
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-3xl flex-col gap-6">
            <div>
                <h1 class="text-2xl font-bold">{{ $t("statements.statement") }}</h1>
                <p class="mt-1 text-sm text-slate-500">
                    {{ props.statement.party.name }} ({{ props.statement.party.code }})
                </p>
                <p class="mt-1 text-sm text-slate-500">{{ props.from }} — {{ props.to }}</p>
                <button
                    type="button"
                    class="mt-3 rounded bg-cyan-600 px-4 py-2 text-sm font-semibold text-white"
                    @click="printStatement"
                >
                    {{ $t("statements.print") }}
                </button>
            </div>

            <EmptyState
                v-if="props.statement.lines.length === 0"
                :title="$t('statements.statement')"
                message=""
            />

            <table v-else class="w-full border-collapse text-sm">
                <thead>
                    <tr class="border-b text-start">
                        <th class="py-2 text-start">{{ $t("app.date") }}</th>
                        <th class="py-2 text-start">{{ $t("statements.document") }}</th>
                        <th class="py-2 text-end">{{ $t("app.debit") }}</th>
                        <th class="py-2 text-end">{{ $t("app.credit") }}</th>
                        <th class="py-2 text-end">{{ $t("statements.running_balance") }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="(line, index) in props.statement.lines"
                        :key="index"
                        class="border-b"
                    >
                        <td class="py-2">{{ line.date }}</td>
                        <td class="py-2">{{ line.number ?? $t(`statements.${line.type}`) }}</td>
                        <td class="py-2 text-end">{{ line.debit }}</td>
                        <td class="py-2 text-end">{{ line.credit }}</td>
                        <td class="py-2 text-end font-semibold">{{ line.running_balance }}</td>
                    </tr>
                </tbody>
            </table>

            <p class="text-sm font-semibold">
                {{ $t("statements.closing_balance") }}: {{ props.statement.closing_balance }}
            </p>
        </div>
    </AppLayout>
</template>
