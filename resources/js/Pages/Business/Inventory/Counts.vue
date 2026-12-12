<script setup lang="ts">
import { Link } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";
import ListFilters from "../../../Components/ListFilters.vue";
import Pagination from "../../../Components/Pagination.vue";

// Stock counts (F6.6): the list with
// warehouse, date and line count.
interface CountRow {
    id: number;
    count_number: string;
    status: string;
    warehouse: { id: number; name: string } | null;
    lines_count: number;
    created_at: string | null;
}

const props = defineProps<{
    business: { id: number; name: string };
    counts: {
        data: CountRow[];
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
            <h1 class="text-2xl font-bold">{{ $t("stock.counts") }}</h1>

            <Link
                :href="`/businesses/${props.business.id}/inventory/counts/create`"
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
                :clear-href="`/businesses/${props.business.id}/inventory/counts`"
            />

            <p
                v-if="props.counts.data.length === 0"
                class="rounded-xl border border-slate-200 bg-white px-4 py-6 text-center text-sm text-slate-500"
            >
                {{ $t("stock.no_results") }}
            </p>
            <ul v-else class="flex flex-col gap-3">
                <li
                    v-for="count in props.counts.data"
                    :key="count.id"
                    class="rounded-xl border border-slate-200 bg-white px-4 py-3"
                >
                    <Link
                        :href="`/businesses/${props.business.id}/inventory/counts/${count.id}`"
                        class="text-sm font-medium text-slate-900 hover:underline"
                    >
                        {{ count.count_number }} — {{ count.warehouse?.name ?? "—" }} —
                        {{ $t("stock.lines_count") }}: {{ count.lines_count }} —
                        {{ $datetime(count.created_at ?? "—") }}
                    </Link>
                    <span
                        class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700"
                    >
                        {{ $t(`stock.statuses.${count.status}`) }}
                    </span>
                </li>
            </ul>

            <Pagination :links="props.counts.links" />
        </div>
    </AppLayout>
</template>
