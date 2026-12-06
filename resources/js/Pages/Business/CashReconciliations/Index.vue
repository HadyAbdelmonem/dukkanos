<script setup lang="ts">
import AppLayout from "../../../Layouts/AppLayout.vue";
import EmptyState from "../../../components/ui/EmptyState.vue";

// The reconciliation list for one cash
// account (F5.9, E5.17).
interface ReconciliationRow {
    id: number;
    reconciliation_date: string;
    expected_closing: string;
    counted_closing: string;
    variance: string;
    status: string;
}

const props = defineProps<{
    business: { id: number; name: string };
    account: { id: number; name_ar: string; name_en: string; currency: string };
    reconciliations: {
        data: ReconciliationRow[];
        current_page: number;
        prev_page_url: string | null;
        next_page_url: string | null;
    };
}>();
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-3xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ $t("statements.reconciliations") }}</h1>
                <p class="mt-1 text-sm text-slate-500">
                    {{ props.account.name_ar }} / {{ props.account.name_en }}
                </p>
                <a
                    class="mt-3 inline-block rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                    :href="`/businesses/${props.business.id}/cash-accounts/${props.account.id}/reconciliations/create`"
                >
                    {{ $t("statements.reconciliation") }}
                </a>
            </div>

            <EmptyState
                v-if="props.reconciliations.data.length === 0"
                :title="$t('statements.reconciliations')"
                message=""
            />

            <ul v-else class="flex flex-col gap-3">
                <li
                    v-for="reconciliation in props.reconciliations.data"
                    :key="reconciliation.id"
                    class="rounded-xl border border-slate-200 bg-white px-4 py-3"
                >
                    <a
                        :href="`/businesses/${props.business.id}/cash-accounts/${props.account.id}/reconciliations/${reconciliation.id}`"
                        class="font-semibold text-cyan-700"
                    >
                        {{ reconciliation.reconciliation_date }}
                    </a>
                    <p class="mt-1 text-sm text-slate-500">
                        {{ $t("statements.expected_closing") }}:
                        {{ reconciliation.expected_closing }}
                        {{ $t("statements.counted_closing") }}: {{ reconciliation.counted_closing }}
                        {{ $t("statements.variance") }}: {{ reconciliation.variance }}
                    </p>
                    <p class="mt-1 text-sm text-slate-500">{{ reconciliation.status }}</p>
                </li>
            </ul>
        </div>
    </AppLayout>
</template>
