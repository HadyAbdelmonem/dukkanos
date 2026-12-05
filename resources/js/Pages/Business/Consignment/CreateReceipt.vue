<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import { computed, ref } from "vue";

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
    <div class="space-y-6 p-6">
        <h1 class="text-2xl font-bold">{{ $t("consignment.create_receipt") }}</h1>

        <form class="space-y-4" @submit.prevent="submit">
            <div>
                <label class="block text-sm font-medium">{{ $t("consignment.supplier") }}</label>
                <select v-model="form.supplier_id" class="mt-1 w-full rounded border px-3 py-2">
                    <option :value="null">—</option>
                    <option
                        v-for="supplier in props.suppliers"
                        :key="supplier.id"
                        :value="supplier.id"
                    >
                        {{ supplier.name }}
                    </option>
                </select>
                <p v-if="form.errors.supplier_id" class="text-sm text-red-600">
                    {{ form.errors.supplier_id }}
                </p>
            </div>

            <div>
                <label class="block text-sm font-medium">{{ $t("consignment.warehouse") }}</label>
                <select v-model="form.warehouse_id" class="mt-1 w-full rounded border px-3 py-2">
                    <option :value="null">—</option>
                    <option
                        v-for="warehouse in warehouses"
                        :key="warehouse.id"
                        :value="warehouse.id"
                    >
                        {{ warehouse.name }}
                    </option>
                </select>
                <p v-if="form.errors.warehouse_id" class="text-sm text-red-600">
                    {{ form.errors.warehouse_id }}
                </p>
            </div>

            <div>
                <label class="block text-sm font-medium">{{ $t("consignment.notes") }}</label>
                <input
                    v-model="form.notes"
                    type="text"
                    class="mt-1 w-full rounded border px-3 py-2"
                />
            </div>

            <div class="rounded border p-4">
                <div class="mb-2 flex items-center justify-between">
                    <h2 class="font-semibold">{{ $t("consignment.lines") }}</h2>
                    <button type="button" class="rounded border px-2 py-1 text-sm" @click="addLine">
                        {{ $t("consignment.add_line") }}
                    </button>
                </div>
                <div
                    v-for="(line, index) in form.lines"
                    :key="index"
                    class="mb-3 grid grid-cols-4 gap-2"
                >
                    <select v-model="line.product_id" class="rounded border px-2 py-1">
                        <option :value="null">—</option>
                        <option
                            v-for="product in props.products"
                            :key="product.id"
                            :value="product.id"
                        >
                            {{ product.name }}
                        </option>
                    </select>
                    <select v-model="line.unit_id" class="rounded border px-2 py-1">
                        <option :value="null">—</option>
                        <option v-for="unit in props.units" :key="unit.id" :value="unit.id">
                            {{ unit.name_ar }}
                        </option>
                    </select>
                    <input
                        v-model="line.quantity"
                        type="number"
                        step="0.001"
                        min="0"
                        :placeholder="$t('consignment.quantity')"
                        class="rounded border px-2 py-1"
                    />
                    <input
                        v-model="line.agreed_unit_cost"
                        type="number"
                        step="0.0001"
                        min="0"
                        :placeholder="$t('consignment.agreed_unit_cost')"
                        class="rounded border px-2 py-1"
                    />
                </div>
                <p v-if="form.errors.lines" class="text-sm text-red-600">{{ form.errors.lines }}</p>
            </div>

            <button
                type="submit"
                :disabled="!canSubmit || form.processing"
                class="rounded bg-slate-900 px-4 py-2 text-sm text-white disabled:opacity-50"
            >
                {{ $t("consignment.save") }}
            </button>
        </form>
    </div>
</template>
