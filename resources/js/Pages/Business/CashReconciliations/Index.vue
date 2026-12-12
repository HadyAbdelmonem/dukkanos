<script setup lang="ts">
import { router } from "@inertiajs/vue3";
import { reactive } from "vue";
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
    filters: { status: string | null; date_from: string | null; date_to: string | null };
    canReconcile: boolean;
}>();

const filters = reactive({
    status: props.filters.status ?? "",
    date_from: props.filters.date_from ?? "",
    date_to: props.filters.date_to ?? "",
});

function applyFilters(): void {
    router.get(
        `/businesses/${props.business.id}/cash-accounts/${props.account.id}/reconciliations`,
        filters,
        { preserveState: true, preserveScroll: true, replace: true },
    );
}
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
                    v-if="props.canReconcile"
                    class="mt-3 inline-block rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                    :href="`/businesses/${props.business.id}/cash-accounts/${props.account.id}/reconciliations/create`"
                >
                    {{ $t("statements.reconciliation") }}
                </a>
            </div>

            <form
                class="flex flex-wrap items-end gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3"
                @submit.prevent="applyFilters"
            >
                <label class="flex flex-col gap-1 text-sm text-slate-600">
                    {{ $t("cash_accounts.status") }}
                    <select
                        v-model="filters.status"
                        class="rounded-lg border border-slate-300 px-2 py-1.5"
                        @change="applyFilters"
                    >
                        <option value="">{{ $t("statements.all_statuses") }}</option>
                        <option value="draft">{{ $t("statements.statuses.draft") }}</option>
                        <option value="completed">
                            {{ $t("statements.statuses.completed") }}
                        </option>
                    </select>
                </label>
                <label class="flex flex-col gap-1 text-sm text-slate-600">
                    {{ $t("cash_accounts.period_from") }}
                    <input
                        v-model="filters.date_from"
                        type="date"
                        class="rounded-lg border border-slate-300 px-2 py-1.5"
                    />
                </label>
                <label class="flex flex-col gap-1 text-sm text-slate-600">
                    {{ $t("cash_accounts.period_to") }}
                    <input
                        v-model="filters.date_to"
                        type="date"
                        class="rounded-lg border border-slate-300 px-2 py-1.5"
                    />
                </label>
                <button
                    type="submit"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white"
                >
                    {{ $t("app.filter") }}
                </button>
            </form>

            <EmptyState
                v-if="props.reconciliations.data.length === 0"
                :title="$t('statements.no_reconciliations')"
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
                        {{ $date(reconciliation.reconciliation_date) }}
                    </a>
                    <p class="mt-1 text-sm text-slate-500">
                        {{ $t("statements.expected_closing") }}:
                        {{ reconciliation.expected_closing }}
                        {{ $t("statements.counted_closing") }}: {{ reconciliation.counted_closing }}
                        {{ $t("statements.variance") }}: {{ reconciliation.variance }}
                    </p>
                    <p class="mt-1">
                        <span
                            class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700"
                        >
                            {{ $t(`statements.statuses.${reconciliation.status}`) }}
                        </span>
                    </p>
                </li>
            </ul>
        </div>
    </AppLayout>
</template>
