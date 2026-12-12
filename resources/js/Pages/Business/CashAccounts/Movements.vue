<script setup lang="ts">
import { router } from "@inertiajs/vue3";
import { reactive } from "vue";
import AppLayout from "../../../Layouts/AppLayout.vue";
import EmptyState from "../../../components/ui/EmptyState.vue";

// The cash-account ledger (F5.7, statement columns F9.1):
// movements in posting order with the running balance per row.
// The balance is computed in the query order, never stored.
// Invoice columns are null when the movement is not a receipt
// allocated to exactly one invoice.
interface MovementRow {
    id: number;
    movement_number: string;
    direction: string;
    signed_amount: string;
    currency: string;
    movement_type: string;
    source_type: string;
    source_number: string | null;
    method_code: string | null;
    external_reference: string | null;
    transaction_at: string;
    posting_status: string;
    running_balance: string;
    source_document_date: string;
    invoice_number: string | null;
    invoice_total: string | null;
    invoice_paid_so_far: string | null;
    invoice_remaining: string | null;
    counterparty_name: string | null;
    employee_name: string | null;
}

const props = defineProps<{
    business: { id: number; name: string };
    account: { id: number; name_ar: string; name_en: string; currency: string; balance: string };
    movements: {
        data: MovementRow[];
        current_page: number;
        prev_page_url: string | null;
        next_page_url: string | null;
    };
    filters: { direction: string | null; date_from: string | null; date_to: string | null };
}>();

const filters = reactive({
    direction: props.filters.direction ?? "",
    date_from: props.filters.date_from ?? "",
    date_to: props.filters.date_to ?? "",
});

function applyFilters(): void {
    router.get(
        `/businesses/${props.business.id}/cash-accounts/${props.account.id}/movements`,
        filters,
        { preserveState: true, preserveScroll: true, replace: true },
    );
}

function printStatement(): void {
    window.print();
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-3xl flex-col gap-6">
            <div>
                <h1 class="text-2xl font-bold">{{ $t("cash_account_movements.title") }}</h1>
                <p class="mt-1 text-sm text-slate-500">
                    {{ props.account.name_ar }} / {{ props.account.name_en }}
                </p>
                <p class="mt-1 text-sm text-slate-500">
                    {{ $t("cash_account_movements.balance") }}: {{ props.account.balance }}
                    {{ props.account.currency }}
                </p>
                <button
                    type="button"
                    class="no-print mt-3 rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold"
                    @click="printStatement"
                >
                    {{ $t("cash_account_movements.print_statement") }}
                </button>
            </div>

            <form
                class="no-print flex flex-wrap items-end gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3"
                @submit.prevent="applyFilters"
            >
                <label class="flex flex-col gap-1 text-sm text-slate-600">
                    {{ $t("cash_account_movements.period_from") }}
                    <input
                        v-model="filters.date_from"
                        type="date"
                        class="rounded-lg border border-slate-300 px-2 py-1.5"
                    />
                </label>
                <label class="flex flex-col gap-1 text-sm text-slate-600">
                    {{ $t("cash_account_movements.period_to") }}
                    <input
                        v-model="filters.date_to"
                        type="date"
                        class="rounded-lg border border-slate-300 px-2 py-1.5"
                    />
                </label>
                <label class="flex flex-col gap-1 text-sm text-slate-600">
                    {{ $t("cash_account_movements.direction") }}
                    <select
                        v-model="filters.direction"
                        class="rounded-lg border border-slate-300 px-2 py-1.5"
                        @change="applyFilters"
                    >
                        <option value="">{{ $t("cash_account_movements.all_directions") }}</option>
                        <option value="in">{{ $t("cash_account_movements.direction_in") }}</option>
                        <option value="out">
                            {{ $t("cash_account_movements.direction_out") }}
                        </option>
                    </select>
                </label>
                <button
                    type="submit"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white"
                >
                    {{ $t("app.filter") }}
                </button>
            </form>

            <EmptyState
                v-if="props.movements.data.length === 0"
                :title="$t('cash_account_movements.no_movements')"
                message=""
            />

            <ul v-else class="flex flex-col gap-3">
                <li
                    v-for="movement in props.movements.data"
                    :key="movement.id"
                    class="rounded-xl border border-slate-200 bg-white px-4 py-3"
                >
                    <div class="flex items-center justify-between gap-4">
                        <span class="text-base font-semibold text-slate-900">
                            {{ movement.movement_number }}
                        </span>
                        <span class="text-sm text-slate-500">
                            {{ movement.signed_amount }} {{ movement.currency }}
                        </span>
                    </div>
                    <p class="mt-1 text-sm text-slate-500">
                        {{ $t(`cash_account_movements.movement_types.${movement.movement_type}`) }}
                        ·
                        {{ movement.source_number ?? movement.source_type }}
                        ·
                        {{ $t(`payments.${movement.posting_status}`) }}
                    </p>
                    <p class="mt-1 text-sm text-slate-500">
                        {{ $t("cash_account_movements.source_document_date") }}:
                        {{ $date(movement.source_document_date) }}
                        ·
                        {{ $t("cash_account_movements.method") }}:
                        {{ movement.method_code ?? "—" }}
                        <span v-if="movement.external_reference">
                            ·
                            {{ $t("cash_account_movements.reference") }}:
                            {{ movement.external_reference }}
                        </span>
                    </p>
                    <p
                        v-if="movement.counterparty_name || movement.employee_name"
                        class="mt-1 text-sm text-slate-500"
                    >
                        <span v-if="movement.counterparty_name">
                            {{ $t("cash_account_movements.counterparty") }}:
                            {{ movement.counterparty_name }}
                        </span>
                        <span v-if="movement.employee_name">
                            ·
                            {{ $t("cash_account_movements.employee") }}:
                            {{ movement.employee_name }}
                        </span>
                    </p>
                    <p v-if="movement.invoice_total !== null" class="mt-1 text-sm text-slate-500">
                        {{ $t("cash_account_movements.invoice_total") }}:
                        {{ movement.invoice_total }} {{ movement.currency }}
                        ·
                        {{ $t("cash_account_movements.invoice_paid_so_far") }}:
                        {{ movement.invoice_paid_so_far }} {{ movement.currency }}
                        ·
                        {{ $t("cash_account_movements.invoice_remaining") }}:
                        {{ movement.invoice_remaining }} {{ movement.currency }}
                    </p>
                    <p class="mt-1 text-sm text-slate-500">
                        {{ $t("cash_account_movements.running_balance") }}:
                        {{ movement.running_balance }} {{ movement.currency }}
                    </p>
                </li>
            </ul>

            <div class="flex items-center justify-between gap-4">
                <a
                    v-if="props.movements.prev_page_url"
                    :href="props.movements.prev_page_url"
                    class="rounded-lg border border-slate-300 px-3 py-1 text-sm font-semibold"
                >
                    {{ $t("app.previous") }}
                </a>
                <span v-else />
                <a
                    v-if="props.movements.next_page_url"
                    :href="props.movements.next_page_url"
                    class="rounded-lg border border-slate-300 px-3 py-1 text-sm font-semibold"
                >
                    {{ $t("app.next") }}
                </a>
            </div>
        </div>
    </AppLayout>
</template>
