<script setup lang="ts">
import { money } from "../../../utils/format";
import { Link } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";
import ListFilters from "../../../Components/ListFilters.vue";
import Pagination from "../../../Components/Pagination.vue";

// Stock transfers (F6.5): the list with
// from/to warehouses, totals and date.
interface TransferRow {
    id: number;
    transfer_number: string;
    status: string;
    from_warehouse: { id: number; name: string } | null;
    to_warehouse: { id: number; name: string } | null;
    lines_count: number;
    total_quantity: string;
    total_value: string;
    created_at: string | null;
}

const props = defineProps<{
    business: { id: number; name: string };
    transfers: {
        data: TransferRow[];
        links: { url: string | null; label: string; active: boolean }[];
    };
    warehouses: { id: number; name: string }[];
    statuses: string[];
    filters: {
        search: string | null;
        status: string | null;
        warehouse_id: string | null;
        date_from: string | null;
        date_to: string | null;
    };
}>();
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-6">
            <h1 class="text-2xl font-bold">{{ $t("stock.transfers") }}</h1>

            <Link
                :href="`/businesses/${props.business.id}/inventory/transfers/create`"
                class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
            >
                {{ $t("app.create") }}
            </Link>

            <ListFilters
                :filters="props.filters"
                :warehouses="props.warehouses"
                :statuses="props.statuses"
                status-prefix="stock.statuses"
                lang-prefix="stock"
                :clear-href="`/businesses/${props.business.id}/inventory/transfers`"
            />

            <p
                v-if="props.transfers.data.length === 0"
                class="rounded-xl border border-slate-200 bg-white px-4 py-6 text-center text-sm text-slate-500"
            >
                {{ $t("stock.no_results") }}
            </p>
            <ul v-else class="flex flex-col gap-3">
                <li
                    v-for="transfer in props.transfers.data"
                    :key="transfer.id"
                    class="rounded-xl border border-slate-200 bg-white px-4 py-3"
                >
                    <Link
                        :href="`/businesses/${props.business.id}/inventory/transfers/${transfer.id}`"
                        class="text-sm font-medium text-slate-900 hover:underline"
                    >
                        {{ transfer.transfer_number }} — {{ $t("stock.from_warehouse") }}:
                        {{ transfer.from_warehouse?.name ?? "—" }} — {{ $t("stock.to_warehouse") }}:
                        {{ transfer.to_warehouse?.name ?? "—" }} — {{ $t("stock.lines_count") }}:
                        {{ transfer.lines_count }} — {{ $t("stock.total_quantity") }}:
                        {{ transfer.total_quantity }} — {{ $t("stock.total_value") }}:
                        {{ money(transfer.total_value, null) }} —
                        {{ $datetime(transfer.created_at ?? "—") }}
                    </Link>
                    <span
                        class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700"
                    >
                        {{ $t(`stock.statuses.${transfer.status}`) }}
                    </span>
                </li>
            </ul>

            <Pagination :links="props.transfers.links" />
        </div>
    </AppLayout>
</template>
