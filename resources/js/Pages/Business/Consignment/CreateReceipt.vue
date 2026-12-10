<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import { money } from "../../../utils/format";
import { computed, reactive } from "vue";
import AppLayout from "../../../Layouts/AppLayout.vue";

// Consignment receipt create (Batch D): live product search by
// name/SKU/barcode (the consignment product-lookup, gated on
// consignment.manage), line removal, line + total value, and
// Arabic inline errors beside every field.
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
    sku: string;
}

interface Unit {
    id: number;
    name_ar: string;
}

interface Line {
    product_id: number | null;
    product_label: string;
    unit_id: number | null;
    quantity: string;
    agreed_unit_cost: string;
}

interface LookupProduct {
    id: number;
    sku: string;
    name_ar: string;
    barcode: string | null;
    unit_id: number | null;
    unit_name: string | null;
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
    lines: [
        { product_id: null, product_label: "", unit_id: null, quantity: "", agreed_unit_cost: "" },
    ] as Line[],
});

form.transform((data) => ({
    supplier_id: data.supplier_id,
    warehouse_id: data.warehouse_id,
    notes: data.notes,
    lines: data.lines.map((line) => ({
        product_id: line.product_id,
        unit_id: line.unit_id,
        quantity: line.quantity,
        agreed_unit_cost: line.agreed_unit_cost,
    })),
}));

const warehouses = computed(() =>
    form.supplier_id === null
        ? props.warehouses
        : props.warehouses.filter((w) => w.supplier_id === form.supplier_id),
);

function fieldError(key: string): string | undefined {
    return (form.errors as Record<string, string | undefined>)[key];
}

function lineError(index: number, field: string): string | undefined {
    return fieldError(`lines.${index}.${field}`);
}

function lineTotal(line: Line): number {
    return Number(line.quantity || 0) * Number(line.agreed_unit_cost || 0);
}

const totalValue = computed(() => form.lines.reduce((sum, line) => sum + lineTotal(line), 0));

// --- Live product search -------------------------------------------
const searchQueries = reactive<Record<number, string>>({});
const searchResults = reactive<Record<number, LookupProduct[]>>({});
const searchOpen = reactive<Record<number, boolean>>({});
const searchTimers: Record<number, ReturnType<typeof setTimeout>> = {};

async function runSearch(index: number): Promise<void> {
    const query = (searchQueries[index] ?? "").trim();
    if (query === "") {
        searchResults[index] = [];
        return;
    }
    try {
        const response = await fetch(
            `/businesses/${props.business.id}/consignment/product-lookup?q=${encodeURIComponent(query)}`,
            { headers: { Accept: "application/json" } },
        );
        searchResults[index] = response.ok
            ? ((await response.json()) as { products: LookupProduct[] }).products
            : [];
    } catch {
        searchResults[index] = [];
    }
}

function onSearchInput(index: number): void {
    searchOpen[index] = true;
    clearTimeout(searchTimers[index]);
    searchTimers[index] = setTimeout(() => void runSearch(index), 250);
}

function pickProduct(index: number, product: LookupProduct): void {
    const line = form.lines[index];
    if (line === undefined) {
        return;
    }
    line.product_id = product.id;
    line.product_label = `${product.name_ar} (${product.sku})`;
    if (product.unit_id !== null) {
        line.unit_id = product.unit_id;
    }
    searchQueries[index] = "";
    searchOpen[index] = false;
}

function onSearchEnter(index: number): void {
    const results = searchResults[index] ?? [];
    const query = (searchQueries[index] ?? "").trim();
    const exact = results.find(
        (row) => row.barcode === query || row.sku.toLowerCase() === query.toLowerCase(),
    );
    if (exact !== undefined) {
        pickProduct(index, exact);
    } else if (results.length === 1 && results[0] !== undefined) {
        pickProduct(index, results[0]);
    }
}

function addLine(): void {
    form.lines.push({
        product_id: null,
        product_label: "",
        unit_id: null,
        quantity: "",
        agreed_unit_cost: "",
    });
}

function removeLine(index: number): void {
    if (form.lines.length > 1) {
        form.lines.splice(index, 1);
    }
}

function submit(): void {
    form.post(`/businesses/${props.business.id}/consignment/receipts`);
}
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
                <p v-if="form.errors.notes" class="text-sm text-red-600">
                    {{ form.errors.notes }}
                </p>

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
                        <div class="relative block text-sm font-medium text-slate-700">
                            <label>
                                {{ $t("consignment.product") }}
                                <input
                                    v-model="searchQueries[index]"
                                    type="search"
                                    :placeholder="
                                        line.product_label || $t('consignment.product_search')
                                    "
                                    class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                    @input="onSearchInput(index)"
                                    @focus="searchOpen[index] = true"
                                    @keydown.enter.prevent="onSearchEnter(index)"
                                />
                            </label>
                            <ul
                                v-if="searchOpen[index] && (searchResults[index]?.length ?? 0) > 0"
                                class="absolute z-10 mt-1 max-h-56 w-full overflow-auto rounded-lg border border-slate-200 bg-white shadow-lg"
                            >
                                <li v-for="product in searchResults[index]" :key="product.id">
                                    <button
                                        type="button"
                                        class="w-full px-3 py-2 text-start text-sm hover:bg-slate-50"
                                        @click="pickProduct(index, product)"
                                    >
                                        {{ product.name_ar }} ({{ product.sku }})
                                    </button>
                                </li>
                            </ul>
                            <p v-if="line.product_label" class="mt-1 text-xs text-slate-500">
                                {{ line.product_label }}
                            </p>
                            <p v-if="lineError(index, 'product_id')" class="text-sm text-red-600">
                                {{ lineError(index, "product_id") }}
                            </p>
                        </div>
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
                            <p v-if="lineError(index, 'unit_id')" class="text-sm text-red-600">
                                {{ lineError(index, "unit_id") }}
                            </p>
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
                            <p v-if="lineError(index, 'quantity')" class="text-sm text-red-600">
                                {{ lineError(index, "quantity") }}
                            </p>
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
                            <p
                                v-if="lineError(index, 'agreed_unit_cost')"
                                class="text-sm text-red-600"
                            >
                                {{ lineError(index, "agreed_unit_cost") }}
                            </p>
                        </label>
                        <div class="flex items-center justify-between gap-2 text-sm lg:col-span-4">
                            <span>
                                {{ $t("consignment.line_total") }}:
                                <strong>{{ money(lineTotal(line), null) }}</strong>
                            </span>
                            <button
                                v-if="form.lines.length > 1"
                                type="button"
                                class="rounded-lg border border-red-300 px-3 py-1.5 text-sm font-medium text-red-700 hover:bg-red-50"
                                @click="removeLine(index)"
                            >
                                {{ $t("consignment.remove_line") }}
                            </button>
                        </div>
                    </div>
                    <p class="text-sm">
                        {{ $t("consignment.total_value") }}:
                        <strong>{{ money(totalValue, null) }}</strong>
                    </p>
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
