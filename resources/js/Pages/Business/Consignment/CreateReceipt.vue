<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import { computed, ref } from "vue";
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

interface Product {
    id: number;
    name: string;
}

interface Unit {
    id: number;
    name_ar: string;
}

interface Line {
    product_id: number | null;
    unit_id: number | null;
    quantity: string;
    agreed_unit_cost: string;
}

const props = defineProps<{
    business: { id: number; name: string };
    suppliers: Supplier[];
    warehouses: Warehouse[];
    products: Product[];
    units: Unit[];
}>();

const form = useForm({
    supplier_id: null as number | null,
    warehouse_id: null as number | null,
    notes: "",
    lines: [{ product_id: null, unit_id: null, quantity: "", agreed_unit_cost: "" }] as Line[],
});

const warehouses = computed(() =>
    form.supplier_id === null
        ? props.warehouses
        : props.warehouses.filter((w) => w.supplier_id === form.supplier_id),
);

function addLine(): void {
    form.lines.push({ product_id: null, unit_id: null, quantity: "", agreed_unit_cost: "" });
}

function submit(): void {
    form.post(`/businesses/${props.business.id}/consignment/receipts`);
}

const canSubmit = ref(true);
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ $t("consignment.create_receipt") }}</h1>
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
                    {{ $t("consignment.notes") }}
                    <input
                        v-model="form.notes"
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
                        class="mb-3 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4"
                    >
                        <label class="block text-sm font-medium text-slate-700">
                            {{ $t("consignment.product") }}
                            <select
                                v-model="line.product_id"
                                class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                            >
                                <option :value="null">—</option>
                                <option
                                    v-for="product in props.products"
                                    :key="product.id"
                                    :value="product.id"
                                >
                                    {{ product.name }}
                                </option>
                            </select>
                        </label>
                        <label class="block text-sm font-medium text-slate-700">
                            {{ $t("units.title") }}
                            <select
                                v-model="line.unit_id"
                                class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                            >
                                <option :value="null">—</option>
                                <option v-for="unit in props.units" :key="unit.id" :value="unit.id">
                                    {{ unit.name_ar }}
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
                        <label class="block text-sm font-medium text-slate-700">
                            {{ $t("consignment.agreed_unit_cost") }}
                            <input
                                v-model="line.agreed_unit_cost"
                                type="number"
                                step="0.0001"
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
                    :disabled="!canSubmit || form.processing"
                    class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                >
                    {{ $t("consignment.save") }}
                </button>
            </form>
        </div>
    </AppLayout>
</template>
