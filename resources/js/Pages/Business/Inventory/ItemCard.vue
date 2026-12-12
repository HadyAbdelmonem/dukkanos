<script setup lang="ts">
import { Link } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";

// The item card (كارت الصنف, F6.11):
// one product's movement history with
// the running balance and valuation.
interface CardRow {
    movement_id: number;
    source_number: string | null;
    created_at: string;
    warehouse: string;
    movement_type: string;
    quantity_in: string | null;
    quantity_out: string | null;
    running_balance: string;
    unit_cost: string;
    valuation: string;
    created_by: string | null;
    source_url: string | null;
    journal_entry_id: number | null;
}

const props = defineProps<{
    business: { id: number; name: string };
    product: { id: number; name_ar: string };
    warehouses: { id: number; name: string }[];
    warehouseId: number | null;
    from: string | null;
    to: string | null;
    movementType: string | null;
    movementTypes: string[];
    card: { rows: CardRow[]; final_balance: string; final_valuation: string };
}>();

function exportUrl(): string {
    const params = new URLSearchParams();
    if (props.warehouseId !== null) params.set("warehouse_id", String(props.warehouseId));
    if (props.from) params.set("from", props.from);
    if (props.to) params.set("to", props.to);
    if (props.movementType) params.set("movement_type", props.movementType);
    return `/businesses/${props.business.id}/inventory/item-card/${props.product.id}/export?${params.toString()}`;
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ props.product.name_ar }}</h1>
            </div>

            <form
                method="get"
                class="flex flex-wrap items-end gap-3 rounded-xl border border-slate-200 bg-white px-4 py-4"
            >
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("stock.warehouse") }}
                    <select
                        name="warehouse_id"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option value="">{{ $t("stock.all_warehouses") }}</option>
                        <option
                            v-for="warehouse in props.warehouses"
                            :key="warehouse.id"
                            :value="warehouse.id"
                            :selected="props.warehouseId === warehouse.id"
                        >
                            {{ warehouse.name }}
                        </option>
                    </select>
                </label>
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("sales.from") }}
                    <input
                        type="date"
                        name="from"
                        :value="props.from ?? ''"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </label>
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("sales.to") }}
                    <input
                        type="date"
                        name="to"
                        :value="props.to ?? ''"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </label>
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("stock.movement_type") }}
                    <select
                        name="movement_type"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option value="">{{ $t("sales.all") }}</option>
                        <option
                            v-for="type in props.movementTypes"
                            :key="type"
                            :value="type"
                            :selected="props.movementType === type"
                        >
                            {{ $t(`stock.movement_types.${type}`) }}
                        </option>
                    </select>
                </label>
                <button
                    type="submit"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                >
                    {{ $t("sales.filters") }}
                </button>
                <a
                    :href="`/businesses/${props.business.id}/inventory/item-card/${props.product.id}`"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                >
                    {{ $t("stock.clear_filters") }}
                </a>
            </form>

            <div class="rounded-xl border border-slate-200 bg-white px-4 py-4 text-sm">
                <p>
                    {{ $t("stock.balance") }}:
                    <span class="font-medium">{{ props.card.final_balance }}</span> —
                    {{ $t("stock.valuation") }}:
                    <span class="font-medium">{{ props.card.final_valuation }}</span>
                </p>

                <a
                    :href="exportUrl()"
                    class="mt-3 inline-block w-fit rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                >
                    {{ $t("stock.export") }}
                </a>
            </div>

            <div class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="bg-slate-50 text-start">
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("stock.date") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("stock.warehouse") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("stock.movement_type") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("stock.document") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("stock.quantity_in") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("stock.quantity_out") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("stock.balance") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("stock.unit_cost") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("stock.valuation") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("stock.recorded_by") }}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-if="props.card.rows.length === 0">
                            <td colspan="10" class="px-4 py-6 text-center text-slate-500">
                                {{ $t("stock.no_results") }}
                            </td>
                        </tr>
                        <tr
                            v-for="row in props.card.rows"
                            :key="row.movement_id"
                            class="border-t border-slate-200"
                        >
                            <td class="px-4 py-2">{{ $datetime(row.created_at) }}</td>
                            <td class="px-4 py-2">{{ row.warehouse }}</td>
                            <td class="px-4 py-2">
                                {{ $t(`stock.movement_types.${row.movement_type}`) }}
                            </td>
                            <td class="px-4 py-2">
                                <Link
                                    v-if="row.source_url"
                                    :href="row.source_url"
                                    class="font-medium text-cyan-700 hover:underline"
                                >
                                    {{ row.source_number }}
                                </Link>
                                <span v-else>{{ row.source_number }}</span>
                                <Link
                                    v-if="row.journal_entry_id !== null"
                                    :href="`/businesses/${props.business.id}/accounting/journals/${row.journal_entry_id}`"
                                    class="font-medium text-cyan-700 hover:underline"
                                >
                                    {{ $t("stock.journal") }}
                                </Link>
                            </td>
                            <td class="px-4 py-2">{{ row.quantity_in ?? "—" }}</td>
                            <td class="px-4 py-2">{{ row.quantity_out ?? "—" }}</td>
                            <td class="px-4 py-2">{{ row.running_balance }}</td>
                            <td class="px-4 py-2">{{ row.unit_cost }}</td>
                            <td class="px-4 py-2">{{ row.valuation }}</td>
                            <td class="px-4 py-2">{{ row.created_by ?? "—" }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </AppLayout>
</template>
