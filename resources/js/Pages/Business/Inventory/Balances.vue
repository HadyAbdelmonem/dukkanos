<script setup lang="ts">
import { money } from "../../../utils/format";
import { Link } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";
import ListFilters from "../../../Components/ListFilters.vue";
import Pagination from "../../../Components/Pagination.vue";

// One warehouse's on-hand balances (F6.2):
// product name/SKU, available quantity and
// stock value, with search/filter/pagination.
interface BalanceRow {
    id: number;
    product_id: number;
    product: { id: number; name_ar: string; sku: string } | null;
    variant: { id: number; name: string; sku: string } | null;
    on_hand: string;
    reserved: string;
    available: string;
    average_cost: string;
    value: string;
}

const props = defineProps<{
    business: { id: number; name: string };
    warehouse: { id: number; name: string };
    balances: {
        data: BalanceRow[];
        links: { url: string | null; label: string; active: boolean }[];
    };
    filters: { search: string | null; availability: string | null };
}>();
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-6">
            <h1 class="text-2xl font-bold">
                {{ $t("stock.balances") }} — {{ props.warehouse.name }}
            </h1>

            <ListFilters
                :filters="props.filters"
                :extra-select="{
                    name: 'availability',
                    labelKey: 'stock.availability',
                    value: props.filters.availability,
                    options: [
                        { value: 'available', labelKey: 'stock.availability_available' },
                        { value: 'out', labelKey: 'stock.availability_out' },
                    ],
                }"
                :show-dates="false"
                status-prefix="stock.statuses"
                lang-prefix="stock"
                :clear-href="`/businesses/${props.business.id}/warehouses/${props.warehouse.id}/balances`"
            />

            <p
                v-if="props.balances.data.length === 0"
                class="rounded-xl border border-slate-200 bg-white px-4 py-6 text-center text-sm text-slate-500"
            >
                {{ $t("stock.no_results") }}
            </p>
            <ul v-else class="flex flex-col gap-3">
                <li
                    v-for="balance in props.balances.data"
                    :key="balance.id"
                    class="rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm"
                >
                    <Link
                        :href="`/businesses/${props.business.id}/inventory/item-card/${balance.product_id}`"
                        class="font-medium text-cyan-700 hover:underline"
                    >
                        {{ balance.product?.name_ar ?? "—" }}
                        <span v-if="balance.variant">— {{ balance.variant.name }}</span>
                    </Link>
                    <span class="text-slate-500">
                        ({{ $t("stock.sku") }}: {{ balance.product?.sku ?? "—" }}) —
                        {{ $t("stock.on_hand") }}: {{ balance.on_hand }} —
                        {{ $t("stock.reserved") }}: {{ balance.reserved }} —
                        {{ $t("stock.available") }}: {{ balance.available }} —
                        {{ $t("stock.average_cost") }}: {{ money(balance.average_cost, null) }} —
                        {{ $t("stock.value") }}: {{ money(balance.value, null) }}
                    </span>
                </li>
            </ul>

            <Pagination :links="props.balances.links" />

            <Link
                :href="`/businesses/${props.business.id}/warehouses/${props.warehouse.id}/movements`"
                class="text-sm font-medium text-cyan-700 hover:underline"
            >
                {{ $t("stock.movements") }}
            </Link>
        </div>
    </AppLayout>
</template>
