<script setup lang="ts">
import { router } from "@inertiajs/vue3";
import { reactive, watch } from "vue";
import AppLayout from "../../../Layouts/AppLayout.vue";
import EmptyState from "../../../components/ui/EmptyState.vue";

// Internal transfers (F5.8): the list of
// transfers with their status.
interface TransferRow {
    id: number;
    transfer_number: string;
    from_account: string;
    to_account: string;
    amount: string;
    fee_amount: string;
    currency: string;
    in_transit: boolean;
    status: string;
    transfer_date: string | null;
}

const props = defineProps<{
    business: { id: number; name: string };
    transfers: {
        data: TransferRow[];
        current_page: number;
        prev_page_url: string | null;
        next_page_url: string | null;
    };
    filters: {
        q: string;
        status: string | null;
        account_id: number | null;
        date_from: string | null;
        date_to: string | null;
    };
    statuses: string[];
    accounts: { id: number; name_ar: string; name_en: string }[];
    canCreate: boolean;
}>();

const filters = reactive({
    q: props.filters.q,
    status: props.filters.status ?? "",
    account_id: props.filters.account_id === null ? "" : String(props.filters.account_id),
    date_from: props.filters.date_from ?? "",
    date_to: props.filters.date_to ?? "",
});

function applyFilters(): void {
    router.get(`/businesses/${props.business.id}/internal-transfers`, filters, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
}

// Live search (Batch C): debounced, filters preserved.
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
            <div class="flex items-center justify-between gap-4">
                <h1 class="text-2xl font-bold">{{ $t("internal_transfers.title") }}</h1>
                <a
                    v-if="props.canCreate"
                    :href="`/businesses/${props.business.id}/internal-transfers/create`"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white"
                >
                    {{ $t("internal_transfers.create") }}
                </a>
            </div>

            <form
                class="flex flex-wrap items-end gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3"
                @submit.prevent="applyFilters"
            >
                <label class="flex min-w-44 flex-1 flex-col gap-1 text-sm text-slate-600">
                    {{ $t("app.actions.search") }}
                    <input
                        v-model="filters.q"
                        type="search"
                        :placeholder="$t('internal_transfers.search_placeholder')"
                        class="rounded-lg border border-slate-300 px-2 py-1.5"
                    />
                </label>
                <label class="flex flex-col gap-1 text-sm text-slate-600">
                    {{ $t("internal_transfers.status") }}
                    <select
                        v-model="filters.status"
                        class="rounded-lg border border-slate-300 px-2 py-1.5"
                        @change="applyFilters"
                    >
                        <option value="">{{ $t("internal_transfers.all_statuses") }}</option>
                        <option v-for="status in props.statuses" :key="status" :value="status">
                            {{ $t(`internal_transfers.statuses.${status}`) }}
                        </option>
                    </select>
                </label>
                <label class="flex flex-col gap-1 text-sm text-slate-600">
                    {{ $t("internal_transfers.account") }}
                    <select
                        v-model="filters.account_id"
                        class="rounded-lg border border-slate-300 px-2 py-1.5"
                        @change="applyFilters"
                    >
                        <option value="">{{ $t("internal_transfers.all_accounts") }}</option>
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
                v-if="props.transfers.data.length === 0"
                :title="$t('internal_transfers.no_transfers')"
                message=""
            />

            <ul v-else class="flex flex-col gap-3">
                <li
                    v-for="transfer in props.transfers.data"
                    :key="transfer.id"
                    class="rounded-xl border border-slate-200 bg-white px-4 py-3"
                >
                    <a
                        :href="`/businesses/${props.business.id}/internal-transfers/${transfer.id}`"
                        class="flex items-center justify-between gap-4"
                    >
                        <span class="text-base font-semibold text-slate-900">
                            {{ transfer.transfer_number }}
                        </span>
                        <span class="text-sm text-slate-500">
                            {{ transfer.amount }} {{ transfer.currency }}
                        </span>
                    </a>
                    <p class="mt-1 text-sm text-slate-500">
                        {{ transfer.from_account }} ← {{ transfer.to_account }}
                        ·
                        {{ $t(`internal_transfers.statuses.${transfer.status}`) }}
                        <span v-if="transfer.transfer_date">
                            · {{ $date(transfer.transfer_date) }}</span
                        >
                    </p>
                </li>
            </ul>

            <div class="flex items-center justify-between gap-4">
                <a
                    v-if="props.transfers.prev_page_url"
                    :href="props.transfers.prev_page_url"
                    class="rounded-lg border border-slate-300 px-3 py-1 text-sm font-semibold"
                >
                    {{ $t("app.previous") }}
                </a>
                <span v-else />
                <a
                    v-if="props.transfers.next_page_url"
                    :href="props.transfers.next_page_url"
                    class="rounded-lg border border-slate-300 px-3 py-1 text-sm font-semibold"
                >
                    {{ $t("app.next") }}
                </a>
            </div>
        </div>
    </AppLayout>
</template>
