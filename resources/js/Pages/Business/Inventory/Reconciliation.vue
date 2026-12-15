<script setup lang="ts">
import { money } from "../../../utils/format";
import { ref } from "vue";
import { Link, useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";
import ConfirmDialog from "../../../components/ui/ConfirmDialog.vue";

// Stock reconciliation (F6.10): the
// drift report, and the rebuild that
// fixes the balance table from the
// ledger — never the ledger itself.
interface KeyRow {
    warehouse_id: number;
    warehouse: string | null;
    product_id: number;
    product: string | null;
    sku: string | null;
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
    in_transit: {
        transfer_number: string;
        product_id: number;
        product: string | null;
        sku: string | null;
        quantity: string;
    }[];
    short_quantities: {
        transfer_number: string;
        product_id: number;
        product: string | null;
        sku: string | null;
        quantity: string;
    }[];
    provisional: {
        warehouse_id: number;
        warehouse: string | null;
        product_id: number;
        product: string | null;
        sku: string | null;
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

const confirmRebuild = ref(false);

function rebuild(): void {
    confirmRebuild.value = false;
    useForm({}).post(`/businesses/${props.business.id}/inventory/reconciliation/rebuild`);
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ $t("stock.reconciliation") }}</h1>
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
                <button
                    type="submit"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                >
                    {{ $t("sales.filters") }}
                </button>
                <a
                    :href="`/businesses/${props.business.id}/inventory/reconciliation`"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                >
                    {{ $t("stock.clear_filters") }}
                </a>
            </form>

            <div class="rounded-xl border border-slate-200 bg-white px-4 py-4 text-sm">
                <p>
                    {{ $t("stock.valuation") }}:
                    <span class="font-medium">{{ money(props.report.valuation_total, null) }}</span>
                    — {{ $t("stock.gl_inventory") }}:
                    <span class="font-medium">{{
                        money(props.report.gl_inventory_balance, null)
                    }}</span>
                    —
                    {{ $t("stock.difference") }}:
                    <span class="font-medium">{{
                        money(props.report.valuation_difference, null)
                    }}</span>
                </p>

                <p class="mt-2">
                    {{ $t("stock.drifted_keys") }}:
                    <span class="font-medium">{{ props.report.drifted_keys }}</span>
                </p>

                <button
                    type="button"
                    class="mt-4 w-fit rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                    @click="confirmRebuild = true"
                >
                    {{ $t("stock.rebuild_balances") }}
                </button>
            </div>

            <div class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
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
                                {{ $t("stock.ledger") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("stock.balance") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("stock.difference") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("stock.reserved_balance") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("stock.reserved_calculated") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("stock.reserved_difference") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("stock.status") }}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-if="props.report.keys.length === 0">
                            <td colspan="9" class="px-4 py-6 text-center text-slate-500">
                                {{ $t("stock.no_results") }}
                            </td>
                        </tr>
                        <tr
                            v-for="key in props.report.keys"
                            :key="`${key.warehouse_id}-${key.product_id}`"
                            class="border-t border-slate-200"
                        >
                            <td class="px-4 py-2">{{ key.warehouse ?? "—" }}</td>
                            <td class="px-4 py-2">
                                {{ key.product ?? "—" }} ({{ $t("stock.sku") }}:
                                {{ key.sku ?? "—" }})
                            </td>
                            <td class="px-4 py-2">{{ key.ledger_quantity }}</td>
                            <td class="px-4 py-2">{{ key.balance_quantity }}</td>
                            <td class="px-4 py-2">{{ key.difference }}</td>
                            <td class="px-4 py-2">{{ key.reserved_balance }}</td>
                            <td class="px-4 py-2">{{ key.reserved_calculated }}</td>
                            <td class="px-4 py-2">{{ key.reserved_difference }}</td>
                            <td class="px-4 py-2">
                                <span
                                    class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700"
                                >
                                    {{ $t(`stock.reconciliation_statuses.${key.status}`) }}
                                </span>
                            </td>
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
                        {{ row.transfer_number }} — {{ row.product ?? "—" }} ({{ $t("stock.sku") }}:
                        {{ row.sku ?? "—" }}) — {{ row.quantity }}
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
                        {{ row.transfer_number }} — {{ row.product ?? "—" }} ({{ $t("stock.sku") }}:
                        {{ row.sku ?? "—" }}) — {{ row.quantity }}
                    </li>
                </ul>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <h2 class="text-base font-semibold">{{ $t("stock.provisional") }}</h2>
                <p v-if="props.report.provisional.length === 0" class="mt-3 text-sm text-slate-500">
                    {{ $t("stock.no_results") }}
                </p>
                <ul v-else class="mt-3 flex flex-col gap-2 text-sm">
                    <li
                        v-for="row in props.report.provisional"
                        :key="`${row.warehouse_id}-${row.product_id}`"
                        class="rounded-lg bg-slate-50 px-3 py-2 font-medium"
                    >
                        {{ row.warehouse ?? "—" }} — {{ row.product ?? "—" }} ({{
                            $t("stock.sku")
                        }}: {{ row.sku ?? "—" }}) — {{ $t("stock.provisional_quantity") }}:
                        {{ row.provisional_quantity }} — {{ $t("stock.provisional_cost") }}:
                        {{ money(row.provisional_cost, null) }}
                    </li>
                </ul>
            </div>

            <Link
                :href="`/businesses/${props.business.id}/inventory/adjustments/create`"
                class="text-sm font-medium text-cyan-700 hover:underline"
            >
                {{ $t("stock.adjustment") }}
            </Link>

            <ConfirmDialog
                :open="confirmRebuild"
                :title="$t('stock.confirm_rebuild_title')"
                :message="$t('stock.confirm_rebuild_message')"
                :confirm-label="$t('stock.rebuild_balances')"
                @confirm="rebuild"
                @cancel="confirmRebuild = false"
            />
        </div>
    </AppLayout>
</template>
