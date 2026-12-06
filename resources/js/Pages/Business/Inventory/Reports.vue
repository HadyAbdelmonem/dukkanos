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
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ $t("stock.reports") }}</h1>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white px-4 py-4 text-sm">
                <p>
                    {{ $t("stock.valuation") }}:
                    <span class="font-medium">{{ props.valuation.total }}</span>
                </p>

                <a
                    :href="exportUrl()"
                    class="mt-3 inline-block w-fit rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                >
                    {{ $t("stock.export_on_hand") }}
                </a>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <h2 class="text-base font-semibold">{{ $t("stock.on_hand") }}</h2>
                <div class="mt-3 overflow-x-auto rounded-xl border border-slate-200">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="bg-slate-50 text-start">
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("stock.warehouse") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("stock.product") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("stock.on_hand") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("stock.reserved") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("stock.available") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("stock.value") }}
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="row in props.onHand"
                                :key="`${row.warehouse_id}-${row.product_id}`"
                                class="border-t border-slate-200"
                            >
                                <td class="px-4 py-2">{{ row.warehouse }}</td>
                                <td class="px-4 py-2">
                                    <Link
                                        :href="`/businesses/${props.business.id}/inventory/item-card/${row.product_id}`"
                                        class="font-medium text-cyan-700 hover:underline"
                                    >
                                        {{ row.product }}
                                    </Link>
                                </td>
                                <td class="px-4 py-2">{{ row.on_hand }}</td>
                                <td class="px-4 py-2">{{ row.reserved }}</td>
                                <td class="px-4 py-2">{{ row.available }}</td>
                                <td class="px-4 py-2">{{ row.value }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <h2 class="text-base font-semibold">{{ $t("stock.low_stock") }}</h2>
                <ul class="mt-3 flex flex-col gap-2 text-sm">
                    <li
                        v-for="row in props.lowStock"
                        :key="`${row.warehouse_id}-${row.product_id}`"
                        class="rounded-lg bg-slate-50 px-3 py-2 font-medium"
                    >
                        {{ row.product }} — {{ row.available }} ({{ row.status }})
                    </li>
                </ul>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <h2 class="text-base font-semibold">{{ $t("stock.count_variances") }}</h2>
                <ul class="mt-3 flex flex-col gap-2 text-sm">
                    <li
                        v-for="row in props.countVariances"
                        :key="row.count_number"
                        class="rounded-lg bg-slate-50 px-3 py-2 font-medium"
                    >
                        {{ row.count_number }} — {{ row.gain }} / {{ row.loss }}
                    </li>
                </ul>
            </div>

            <Link
                :href="`/businesses/${props.business.id}/inventory/transfers`"
                class="text-sm font-medium text-cyan-700 hover:underline"
            >
                {{ $t("stock.transfers") }}
            </Link>
        </div>
    </AppLayout>
</template>
