<script setup lang="ts">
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
}

const props = defineProps<{
    business: { id: number; name: string };
    transfers: {
        data: TransferRow[];
        current_page: number;
        prev_page_url: string | null;
        next_page_url: string | null;
    };
}>();
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-3xl flex-col gap-6">
            <div class="flex items-center justify-between gap-4">
                <h1 class="text-2xl font-bold">{{ $t("internal_transfers.title") }}</h1>
                <a
                    :href="`/businesses/${props.business.id}/internal-transfers/create`"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white"
                >
                    {{ $t("internal_transfers.create") }}
                </a>
            </div>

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
