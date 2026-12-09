<script setup lang="ts">
import { router } from "@inertiajs/vue3";
import { reactive, watch } from "vue";
import AppLayout from "../../../Layouts/AppLayout.vue";
import EmptyState from "../../../components/ui/EmptyState.vue";

// Global transaction search (F9.1): one query over the
// cash-account movement ledger, permission-scoped to the
// accounts this user may view. Each row links to its account
// ledger and, when the F5.10 seam knows it, to the source
// document itself.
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
    source_document_date: string;
    invoice_number: string | null;
    invoice_total: string | null;
    invoice_paid_so_far: string | null;
    invoice_remaining: string | null;
    counterparty_name: string | null;
    employee_name: string | null;
    account_id: number | null;
    account_name: string | null;
    ledger_url: string | null;
    source_url: string | null;
    source_label: string | null;
}

interface Filters {
    q: string;
    account_id: number | null;
    branch_id: number | null;
    method_id: number | null;
    user_id: number | null;
    direction: string | null;
    date_from: string | null;
    date_to: string | null;
}

const props = defineProps<{
    business: { id: number; name: string };
    movements: {
        data: MovementRow[];
        current_page: number;
        last_page: number;
        prev_page_url: string | null;
        next_page_url: string | null;
        total: number;
    };
    filters: Filters;
    accounts: { id: number; name_ar: string; name_en: string }[];
}>();

const filters = reactive({
    q: props.filters.q,
    account_id: props.filters.account_id === null ? "" : String(props.filters.account_id),
    direction: props.filters.direction ?? "",
    date_from: props.filters.date_from ?? "",
    date_to: props.filters.date_to ?? "",
});

function applyFilters(): void {
    router.get(`/businesses/${props.business.id}/cash/search`, filters, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
}

// Live search (Batch C): debounced typing, filters preserved.
let searchTimer: ReturnType<typeof setTimeout> | undefined;
watch(
    () => filters.q,
    () => {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(applyFilters, 300);
    },
);
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-3xl flex-col gap-6">
            <div>
                <h1 class="text-2xl font-bold">{{ $t("cash_accounts.search_title") }}</h1>
                <p class="mt-1 text-sm text-slate-500">{{ props.business.name }}</p>
            </div>

            <form
                class="flex flex-col gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3"
                @submit.prevent="applyFilters"
            >
                <label class="block text-sm font-medium text-slate-700">
                    {{ $t("cash_accounts.search_placeholder") }}
                    <input
                        v-model="filters.q"
                        type="search"
                        :placeholder="$t('cash_accounts.search_placeholder')"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </label>
                <div class="flex flex-wrap items-end gap-3">
                    <label class="flex flex-col gap-1 text-sm text-slate-600">
                        {{ $t("cash_accounts.account") }}
                        <select
                            v-model="filters.account_id"
                            class="rounded-lg border border-slate-300 px-2 py-1.5"
                            @change="applyFilters"
                        >
                            <option value="">{{ $t("cash_accounts.all_accounts") }}</option>
                            <option
                                v-for="account in props.accounts"
                                :key="account.id"
                                :value="String(account.id)"
                            >
                                {{ account.name_ar }}
                            </option>
                        </select>
                    </label>
                    <label class="flex flex-col gap-1 text-sm text-slate-600">
                        {{ $t("cash_accounts.direction") }}
                        <select
                            v-model="filters.direction"
                            class="rounded-lg border border-slate-300 px-2 py-1.5"
                            @change="applyFilters"
                        >
                            <option value="">{{ $t("cash_accounts.all_directions") }}</option>
                            <option value="in">
                                {{ $t("cash_accounts.direction_in") }}
                            </option>
                            <option value="out">
                                {{ $t("cash_accounts.direction_out") }}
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
                        {{ $t("cash_accounts.search_button") }}
                    </button>
                </div>
            </form>

            <EmptyState
                v-if="props.movements.data.length === 0"
                :title="$t('cash_accounts.no_results')"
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
                        {{ movement.account_name }} ·
                        {{ $t(`cash_account_movements.movement_types.${movement.movement_type}`) }}
                        ·
                        {{ movement.source_number ?? movement.source_type }}
                    </p>
                    <p v-if="movement.counterparty_name" class="mt-1 text-sm text-slate-500">
                        {{ $t("cash_account_movements.counterparty") }}:
                        {{ movement.counterparty_name }}
                    </p>
                    <p class="mt-2 flex gap-4 text-sm">
                        <a
                            v-if="movement.ledger_url"
                            :href="movement.ledger_url"
                            class="font-semibold text-slate-700 hover:underline"
                        >
                            {{ $t("cash_accounts.view_ledger") }}
                        </a>
                        <a
                            v-if="movement.source_url"
                            :href="movement.source_url"
                            class="font-semibold text-slate-700 hover:underline"
                        >
                            {{ movement.source_label ?? $t("cash_accounts.source_document") }}
                        </a>
                    </p>
                </li>
            </ul>

            <div
                v-if="props.movements.last_page > 1"
                class="flex items-center justify-between text-sm text-slate-500"
            >
                <a
                    v-if="props.movements.prev_page_url"
                    :href="props.movements.prev_page_url"
                    class="rounded-lg border border-slate-300 px-3 py-1.5 hover:bg-slate-50"
                >
                    {{ $t("audit.previous") }}
                </a>
                <span v-else />
                <span>
                    {{ $t("audit.page") }} {{ props.movements.current_page }} /
                    {{ props.movements.last_page }}
                </span>
                <a
                    v-if="props.movements.next_page_url"
                    :href="props.movements.next_page_url"
                    class="rounded-lg border border-slate-300 px-3 py-1.5 hover:bg-slate-50"
                >
                    {{ $t("audit.next") }}
                </a>
                <span v-else />
            </div>
        </div>
    </AppLayout>
</template>
