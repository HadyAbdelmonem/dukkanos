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
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ $t("stock.reconciliation") }}</h1>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white px-4 py-4 text-sm">
                <p>
                    {{ $t("stock.valuation") }}:
                    <span class="font-medium">{{ props.report.valuation_total }}</span> —
                    {{ $t("stock.gl_inventory") }}:
                    <span class="font-medium">{{ props.report.gl_inventory_balance ?? "—" }}</span>
                    —
                    {{ $t("stock.difference") }}:
                    <span class="font-medium">{{ props.report.valuation_difference ?? "—" }}</span>
                </p>

                <p class="mt-2">
                    {{ $t("stock.drifted_keys") }}:
                    <span class="font-medium">{{ props.report.drifted_keys }}</span>
                </p>

                <button
                    type="button"
                    class="mt-4 w-fit rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                    @click="rebuild"
                >
                    {{ $t("stock.rebuild_balances") }}
                </button>
            </div>

            <div class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="bg-slate-50 text-start">
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("stock.product") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("stock.ledger") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("stock.balance") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("stock.difference") }}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="key in props.report.keys"
                            :key="`${key.warehouse_id}-${key.product_id}`"
                            class="border-t border-slate-200"
                        >
                            <td class="px-4 py-2">{{ key.product_id }}</td>
                            <td class="px-4 py-2">{{ key.ledger_quantity }}</td>
                            <td class="px-4 py-2">{{ key.balance_quantity }}</td>
                            <td class="px-4 py-2">{{ key.difference }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div
                v-if="props.report.in_transit.length > 0"
                class="rounded-xl border border-slate-200 bg-white px-4 py-4"
            >
                <h2 class="text-base font-semibold">{{ $t("stock.in_transit") }}</h2>
                <ul class="mt-3 flex flex-col gap-2 text-sm">
                    <li
                        v-for="row in props.report.in_transit"
                        :key="row.transfer_number"
                        class="rounded-lg bg-slate-50 px-3 py-2 font-medium"
                    >
                        {{ row.transfer_number }} — {{ row.quantity }}
                    </li>
                </ul>
            </div>

            <div
                v-if="props.report.short_quantities.length > 0"
                class="rounded-xl border border-slate-200 bg-white px-4 py-4"
            >
                <h2 class="text-base font-semibold">{{ $t("stock.short_quantities") }}</h2>
                <ul class="mt-3 flex flex-col gap-2 text-sm">
                    <li
                        v-for="row in props.report.short_quantities"
                        :key="row.transfer_number"
                        class="rounded-lg bg-slate-50 px-3 py-2 font-medium"
                    >
                        {{ row.transfer_number }} — {{ row.quantity }}
                    </li>
                </ul>
            </div>

            <Link
                :href="`/businesses/${props.business.id}/inventory/adjustments/create`"
                class="text-sm font-medium text-cyan-700 hover:underline"
            >
                {{ $t("stock.adjustment") }}
            </Link>
        </div>
    </AppLayout>
</template>
