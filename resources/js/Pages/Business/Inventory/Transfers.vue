<script setup lang="ts">
import { Link } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";

// Stock transfers (F6.5): the list.
interface TransferRow {
    id: number;
    transfer_number: string;
    status: string;
}

const props = defineProps<{
    business: { id: number; name: string };
    transfers: { data: TransferRow[] };
}>();
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-3xl flex-col gap-6">
            <h1 class="text-2xl font-bold">{{ $t("stock.transfers") }}</h1>

            <Link
                :href="`/businesses/${props.business.id}/inventory/transfers/create`"
                class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
            >
                {{ $t("app.create") }}
            </Link>

            <ul class="flex flex-col gap-3">
                <li
                    v-for="transfer in props.transfers.data"
                    :key="transfer.id"
                    class="rounded-xl border border-slate-200 bg-white px-4 py-3"
                >
                    <Link
                        :href="`/businesses/${props.business.id}/inventory/transfers/${transfer.id}`"
                        class="text-sm font-medium text-slate-900 hover:underline"
                    >
                        {{ transfer.transfer_number }} —
                        {{ $t(`stock.statuses.${transfer.status}`) }}
                    </Link>
                </li>
            </ul>
        </div>
    </AppLayout>
</template>
