<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import { computed } from "vue";
import AppLayout from "../../../Layouts/AppLayout.vue";

interface Supplier {
    id: number;
    name: string;
}

interface Warehouse {
    id: number;
    name: string;
    supplier_id: number | null;
}

interface Lot {
    id: number;
    product_name: string;
    receipt_number: string;
    supplier_id: number;
    warehouse_id: number;
    quantity_remaining: string;
}

interface Line {
    consignment_receipt_line_id: number | null;
    quantity: string;
}

const props = defineProps<{
    business: { id: number; name: string };
    suppliers: Supplier[];
    warehouses: Warehouse[];
    lots: Lot[];
}>();

const form = useForm({
    supplier_id: null as number | null,
    warehouse_id: null as number | null,
    reason: "",
    lines: [{ consignment_receipt_line_id: null, quantity: "" }] as Line[],
});

const warehouses = computed(() =>
    form.supplier_id === null
        ? props.warehouses
        : props.warehouses.filter((w) => w.supplier_id === form.supplier_id),
);

const lots = computed(() =>
    props.lots.filter(
        (lot) =>
            (form.supplier_id === null || lot.supplier_id === form.supplier_id) &&
            (form.warehouse_id === null || lot.warehouse_id === form.warehouse_id),
    ),
);

function addLine(): void {
    form.lines.push({ consignment_receipt_line_id: null, quantity: "" });
}

function submit(): void {
    form.post(`/businesses/${props.business.id}/consignment/returns`);
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ $t("consignment.create_return") }}</h1>
            </div>

            <form
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-4"
                @submit.prevent="submit"
            >
                <label class="block text-sm font-medium text-slate-700">
                    {{ $t("consignment.supplier") }}
                    <select
                        v-model="form.supplier_id"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option :value="null">—</option>
                        <option
                            v-for="supplier in props.suppliers"
                            :key="supplier.id"
                            :value="supplier.id"
                        >
                            {{ supplier.name }}
                        </option>
                    </select>
                </label>
                <p v-if="form.errors.supplier_id" class="text-sm text-red-600">
                    {{ form.errors.supplier_id }}
                </p>

                <label class="block text-sm font-medium text-slate-700">
                    {{ $t("consignment.warehouse") }}
                    <select
                        v-model="form.warehouse_id"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option :value="null">—</option>
                        <option
                            v-for="warehouse in warehouses"
                            :key="warehouse.id"
                            :value="warehouse.id"
                        >
                            {{ warehouse.name }}
                        </option>
                    </select>
                </label>
                <p v-if="form.errors.warehouse_id" class="text-sm text-red-600">
                    {{ form.errors.warehouse_id }}
                </p>

                <label class="block text-sm font-medium text-slate-700">
                    {{ $t("consignment.reason") }}
                    <input
                        v-model="form.reason"
                        type="text"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </label>

                <div class="rounded-lg border border-slate-200 p-3">
                    <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
                        <h2 class="text-base font-semibold">{{ $t("consignment.lines") }}</h2>
                        <button
                            type="button"
                            class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                            @click="addLine"
                        >
                            {{ $t("consignment.add_line") }}
                        </button>
                    </div>
                    <div
                        v-for="(line, index) in form.lines"
                        :key="index"
                        class="mb-3 grid grid-cols-1 gap-3 sm:grid-cols-2"
                    >
                        <label class="block text-sm font-medium text-slate-700">
                            {{ $t("consignment.lot") }}
                            <select
                                v-model="line.consignment_receipt_line_id"
                                class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                            >
                                <option :value="null">—</option>
                                <option v-for="lot in lots" :key="lot.id" :value="lot.id">
                                    {{ lot.product_name }} — {{ lot.receipt_number }} ({{
                                        lot.quantity_remaining
                                    }})
                                </option>
                            </select>
                        </label>
                        <label class="block text-sm font-medium text-slate-700">
                            {{ $t("consignment.quantity") }}
                            <input
                                v-model="line.quantity"
                                type="number"
                                step="0.001"
                                min="0"
                                class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                            />
                        </label>
                    </div>
                    <p v-if="form.errors.lines" class="text-sm text-red-600">
                        {{ form.errors.lines }}
                    </p>
                </div>

                <button
                    type="submit"
                    :disabled="form.processing"
                    class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                >
                    {{ $t("consignment.save") }}
                </button>
            </form>
        </div>
    </AppLayout>
</template>
