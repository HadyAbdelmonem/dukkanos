<script setup lang="ts">
import { Link } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";

// The stock reports (F6.11): on hand,
// low/out of stock, valuation, count
// variances. Transfer status is the
// existing transfers index.
interface OnHandRow {
    warehouse_id: number;
    warehouse: string;
    product_id: number;
    product: string;
    on_hand: string;
    reserved: string;
    available: string;
    average_cost: string;
    value: string;
}

interface LowRow extends OnHandRow {
    minimum_stock: string | null;
    status: string;
}

const props = defineProps<{
    business: { id: number; name: string };
    warehouses: { id: number; name: string }[];
    warehouseId: number | null;
    onHand: OnHandRow[];
    lowStock: LowRow[];
    valuation: {
        rows: {
            warehouse_id: number;
            product_id: number;
            on_hand: string;
            average_cost: string;
            value: string;
        }[];
        total: string;
    };
    countVariances: {
        count_number: string;
        warehouse: string;
        status: string;
        variance_lines: number;
        gain: string;
        loss: string;
    }[];
}>();

function exportUrl(): string {
    const params = new URLSearchParams();
    if (props.warehouseId !== null) params.set("warehouse_id", String(props.warehouseId));
    return `/businesses/${props.business.id}/inventory/reports/on-hand/export?${params.toString()}`;
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-4xl flex-col gap-6">
            <h1 class="text-2xl font-bold">{{ $t("stock.reports") }}</h1>

            <p>{{ $t("stock.valuation") }}: {{ props.valuation.total }}</p>

            <a :href="exportUrl()" class="w-fit rounded bg-cyan-700 px-4 py-2 text-white">
                {{ $t("stock.export_on_hand") }}
            </a>

            <h2 class="font-bold">{{ $t("stock.on_hand") }}</h2>
            <table class="w-full text-sm">
                <thead>
                    <tr>
                        <th>{{ $t("stock.warehouse") }}</th>
                        <th>{{ $t("stock.product") }}</th>
                        <th>{{ $t("stock.on_hand") }}</th>
                        <th>{{ $t("stock.reserved") }}</th>
                        <th>{{ $t("stock.available") }}</th>
                        <th>{{ $t("stock.value") }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="row in props.onHand" :key="`${row.warehouse_id}-${row.product_id}`">
                        <td>{{ row.warehouse }}</td>
                        <td>
                            <Link
                                :href="`/businesses/${props.business.id}/inventory/item-card/${row.product_id}`"
                            >
                                {{ row.product }}
                            </Link>
                        </td>
                        <td>{{ row.on_hand }}</td>
                        <td>{{ row.reserved }}</td>
                        <td>{{ row.available }}</td>
                        <td>{{ row.value }}</td>
                    </tr>
                </tbody>
            </table>

            <h2 class="font-bold">{{ $t("stock.low_stock") }}</h2>
            <ul>
                <li v-for="row in props.lowStock" :key="`${row.warehouse_id}-${row.product_id}`">
                    {{ row.product }} — {{ row.available }} ({{ row.status }})
                </li>
            </ul>

            <h2 class="font-bold">{{ $t("stock.count_variances") }}</h2>
            <ul>
                <li v-for="row in props.countVariances" :key="row.count_number">
                    {{ row.count_number }} — {{ row.gain }} / {{ row.loss }}
                </li>
            </ul>

            <Link :href="`/businesses/${props.business.id}/inventory/transfers`">
                {{ $t("stock.transfers") }}
            </Link>
        </div>
    </AppLayout>
</template>
