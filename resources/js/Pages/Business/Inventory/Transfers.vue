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

            <Link :href="`/businesses/${props.business.id}/inventory/transfers/create`">
                {{ $t("app.create") }}
            </Link>

            <ul class="flex flex-col gap-2">
                <li v-for="transfer in props.transfers.data" :key="transfer.id">
                    <Link
                        :href="`/businesses/${props.business.id}/inventory/transfers/${transfer.id}`"
                    >
                        {{ transfer.transfer_number }} —
                        {{ $t(`stock.statuses.${transfer.status}`) }}
                    </Link>
                </li>
            </ul>
        </div>
    </AppLayout>
</template>
