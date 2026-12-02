<script setup lang="ts">
import { Link, useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";

// Stock reconciliation (F6.10): the
// drift report, and the rebuild that
// fixes the balance table from the
// ledger — never the ledger itself.
interface KeyRow {
    warehouse_id: number;
    product_id: number;
    variant_id: number | null;
    ledger_quantity: string;
    balance_quantity: string;
    difference: string;
    reserved_balance: string;
    reserved_calculated: string;
    reserved_difference: string;
    status: string;
}

interface Report {
    keys: KeyRow[];
    drifted_keys: number;
    valuation_total: string;
    gl_inventory_balance: string | null;
    valuation_difference: string | null;
    in_transit: { transfer_number: string; product_id: number; quantity: string }[];
    short_quantities: { transfer_number: string; product_id: number; quantity: string }[];
    provisional: {
        warehouse_id: number;
        product_id: number;
        variant_id: number | null;
        provisional_quantity: string;
        provisional_cost: string;
    }[];
}

const props = defineProps<{
    business: { id: number; name: string };
    warehouses: { id: number; name: string }[];
    warehouseId: number | null;
    report: Report;
}>();

function rebuild(): void {
    useForm({}).post(`/businesses/${props.business.id}/inventory/reconciliation/rebuild`);
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-4xl flex-col gap-6">
            <h1 class="text-2xl font-bold">{{ $t("stock.reconciliation") }}</h1>

            <p>
                {{ $t("stock.valuation") }}: {{ props.report.valuation_total }} —
                {{ $t("stock.gl_inventory") }}: {{ props.report.gl_inventory_balance ?? "—" }} —
                {{ $t("stock.difference") }}: {{ props.report.valuation_difference ?? "—" }}
            </p>

            <p>{{ $t("stock.drifted_keys") }}: {{ props.report.drifted_keys }}</p>

            <button
                type="button"
                class="w-fit rounded bg-cyan-700 px-4 py-2 text-white"
                @click="rebuild"
            >
                {{ $t("stock.rebuild_balances") }}
            </button>

            <table class="w-full text-sm">
                <thead>
                    <tr>
                        <th>{{ $t("stock.product") }}</th>
                        <th>{{ $t("stock.ledger") }}</th>
                        <th>{{ $t("stock.balance") }}</th>
                        <th>{{ $t("stock.difference") }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="key in props.report.keys"
                        :key="`${key.warehouse_id}-${key.product_id}`"
                    >
                        <td>{{ key.product_id }}</td>
                        <td>{{ key.ledger_quantity }}</td>
                        <td>{{ key.balance_quantity }}</td>
                        <td>{{ key.difference }}</td>
                    </tr>
                </tbody>
            </table>

            <div v-if="props.report.in_transit.length > 0">
                <h2 class="font-bold">{{ $t("stock.in_transit") }}</h2>
                <ul>
                    <li v-for="row in props.report.in_transit" :key="row.transfer_number">
                        {{ row.transfer_number }} — {{ row.quantity }}
                    </li>
                </ul>
            </div>

            <div v-if="props.report.short_quantities.length > 0">
                <h2 class="font-bold">{{ $t("stock.short_quantities") }}</h2>
                <ul>
                    <li v-for="row in props.report.short_quantities" :key="row.transfer_number">
                        {{ row.transfer_number }} — {{ row.quantity }}
                    </li>
                </ul>
            </div>

            <Link :href="`/businesses/${props.business.id}/inventory/adjustments/create`">
                {{ $t("stock.adjustment") }}
            </Link>
        </div>
    </AppLayout>
</template>
