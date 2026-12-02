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
        <div class="mx-auto flex max-w-4xl flex-col gap-6">
            <h1 class="text-2xl font-bold">{{ props.product.name_ar }}</h1>

            <p>
                {{ $t("stock.balance") }}: {{ props.card.final_balance }} —
                {{ $t("stock.valuation") }}: {{ props.card.final_valuation }}
            </p>

            <a :href="exportUrl()" class="w-fit rounded bg-cyan-700 px-4 py-2 text-white">
                {{ $t("stock.export") }}
            </a>

            <table class="w-full text-sm">
                <thead>
                    <tr>
                        <th>{{ $t("stock.date") }}</th>
                        <th>{{ $t("stock.warehouse") }}</th>
                        <th>{{ $t("stock.movement_type") }}</th>
                        <th>{{ $t("stock.document") }}</th>
                        <th>{{ $t("stock.quantity_in") }}</th>
                        <th>{{ $t("stock.quantity_out") }}</th>
                        <th>{{ $t("stock.balance") }}</th>
                        <th>{{ $t("stock.unit_cost") }}</th>
                        <th>{{ $t("stock.valuation") }}</th>
                        <th>{{ $t("stock.recorded_by") }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="row in props.card.rows" :key="row.movement_id">
                        <td>{{ row.created_at }}</td>
                        <td>{{ row.warehouse }}</td>
                        <td>{{ row.movement_type }}</td>
                        <td>
                            <Link v-if="row.source_url" :href="row.source_url">{{
                                row.source_number
                            }}</Link>
                            <span v-else>{{ row.source_number }}</span>
                            <Link
                                v-if="row.journal_entry_id !== null"
                                :href="`/businesses/${props.business.id}/accounting/journals/${row.journal_entry_id}`"
                            >
                                {{ $t("stock.journal") }}
                            </Link>
                        </td>
                        <td>{{ row.quantity_in ?? "—" }}</td>
                        <td>{{ row.quantity_out ?? "—" }}</td>
                        <td>{{ row.running_balance }}</td>
                        <td>{{ row.unit_cost }}</td>
                        <td>{{ row.valuation }}</td>
                        <td>{{ row.created_by ?? "—" }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </AppLayout>
</template>
