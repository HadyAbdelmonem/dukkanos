<script setup lang="ts">
import { computed, ref } from "vue";
import { money } from "../../../utils/format";
import { Link, useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";

interface ReceiptLine {
    id: number;
    product_name: string;
    sku: string;
    base_quantity: string;
    unit_cost: string;
    weight_kg: string;
    volume_m3: string;
}

interface Receipt {
    id: number;
    document_number: string;
    invoice_number: string | null;
    supplier_id: number | null;
    supplier_name: string | null;
    currency: string;
    exchange_rate: string;
    received_at: string | null;
    lines: ReceiptLine[];
}

interface Supplier {
    id: number;
    name: string;
}

const props = defineProps<{
    business: { id: number; name: string };
    baseCurrency: string;
    suppliers: Supplier[];
    receipts: Receipt[];
    methods: string[];
    componentTypes: string[];
}>();

const form = useForm({
    supplier_id: "" as string | number,
    allocation_method: props.methods[0] ?? "by_value",
    notes: "",
    components: [{ component_type: "freight", amount: "", description: "" }],
    receipt_ids: [] as number[],
});

const total = computed(() =>
    form.components.reduce((sum, component) => sum + (Number(component.amount) || 0), 0),
);

function addComponent(): void {
    form.components.push({ component_type: "other", amount: "", description: "" });
}

function removeComponent(index: number): void {
    if (form.components.length > 1) {
        form.components.splice(index, 1);
    }
}

function fieldError(key: string): string | undefined {
    return (form.errors as Record<string, string | undefined>)[key];
}

function componentError(index: number, field: string): string | undefined {
    return fieldError(`components.${index}.${field}`);
}

// Receipts are filtered by the chosen supplier by default
// (Batch D brief); the document supplier is often the freight
// forwarder, not the goods supplier, so "show all" un-filters
// without dropping an existing selection.
const receiptSearch = ref("");
const showAllReceipts = ref(false);

const visibleReceipts = computed(() => {
    const query = receiptSearch.value.trim().toLowerCase();
    return props.receipts.filter((receipt) => {
        const supplierMatches =
            showAllReceipts.value ||
            form.supplier_id === "" ||
            receipt.supplier_id === Number(form.supplier_id) ||
            form.receipt_ids.includes(receipt.id);
        const searchMatches =
            query === "" ||
            receipt.document_number.toLowerCase().includes(query) ||
            (receipt.invoice_number ?? "").toLowerCase().includes(query) ||
            (receipt.supplier_name ?? "").toLowerCase().includes(query) ||
            receipt.lines.some(
                (line) =>
                    line.product_name.toLowerCase().includes(query) ||
                    line.sku.toLowerCase().includes(query),
            );
        return supplierMatches && searchMatches;
    });
});

// Allocation preview mirroring LandedCostAllocator's bases:
// value = unit_cost x base_quantity x invoice rate, quantity =
// base_quantity, weight/volume = product weight/volume x
// base_quantity; the last non-zero-basis line absorbs the
// rounding remainder so the preview sums to the total.
interface PreviewRow {
    receipt_number: string;
    product_name: string;
    sku: string;
    basis: number;
    share: number;
    allocated: number;
}

const preview = computed<PreviewRow[]>(() => {
    const rows: PreviewRow[] = [];
    for (const receipt of props.receipts) {
        if (!form.receipt_ids.includes(receipt.id)) {
            continue;
        }
        for (const line of receipt.lines) {
            const quantity = Number(line.base_quantity || 0);
            const basis =
                form.allocation_method === "by_quantity"
                    ? quantity
                    : form.allocation_method === "by_weight"
                      ? quantity * Number(line.weight_kg || 0)
                      : form.allocation_method === "by_volume"
                        ? quantity * Number(line.volume_m3 || 0)
                        : Number(line.unit_cost || 0) *
                          quantity *
                          Number(receipt.exchange_rate || 1);
            rows.push({
                receipt_number: receipt.document_number,
                product_name: line.product_name,
                sku: line.sku,
                basis,
                share: 0,
                allocated: 0,
            });
        }
    }
    const totalBasis = rows.reduce((sum, row) => sum + row.basis, 0);
    if (totalBasis <= 0 || total.value <= 0) {
        return rows;
    }
    let remainderIndex = -1;
    rows.forEach((row, index) => {
        if (row.basis > 0) {
            remainderIndex = index;
        }
    });
    let allocatedSoFar = 0;
    rows.forEach((row, index) => {
        row.share = (row.basis / totalBasis) * 100;
        if (index === remainderIndex) {
            row.allocated = Math.round((total.value - allocatedSoFar) * 10000) / 10000;
        } else {
            row.allocated = Math.round(((total.value * row.basis) / totalBasis) * 10000) / 10000;
            allocatedSoFar += row.allocated;
        }
    });
    return rows;
});

const previewZeroBasis = computed(
    () => preview.value.length > 0 && preview.value.every((row) => row.basis <= 0),
);

function toggleReceipt(id: number): void {
    const index = form.receipt_ids.indexOf(id);
    if (index >= 0) {
        form.receipt_ids.splice(index, 1);
    } else {
        form.receipt_ids.push(id);
    }
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ $t("landed_cost.create") }}</h1>
                <p class="mt-1 text-sm text-slate-500">{{ $t("landed_cost.subtitle") }}</p>
            </div>

            <form
                class="flex flex-col gap-6"
                @submit.prevent="form.post(`/businesses/${props.business.id}/landed-cost`)"
            >
                <div
                    class="grid grid-cols-1 gap-4 rounded-xl border border-slate-200 bg-white px-4 py-4 md:grid-cols-2"
                >
                    <label class="block text-sm font-medium text-slate-700">
                        {{ $t("landed_cost.supplier") }}
                        <select
                            v-model="form.supplier_id"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option value="" disabled>{{ $t("landed_cost.supplier") }}</option>
                            <option
                                v-for="supplier in props.suppliers"
                                :key="supplier.id"
                                :value="supplier.id"
                            >
                                {{ supplier.name }}
                            </option>
                        </select>
                        <p v-if="form.errors.supplier_id" class="mt-1 text-sm text-red-600">
                            {{ form.errors.supplier_id }}
                        </p>
                    </label>
                    <label class="block text-sm font-medium text-slate-700">
                        {{ $t("landed_cost.allocation_method") }}
                        <select
                            v-model="form.allocation_method"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option v-for="method in props.methods" :key="method" :value="method">
                                {{ $t(`landed_cost.${method}`) }}
                            </option>
                        </select>
                        <p v-if="form.errors.allocation_method" class="mt-1 text-sm text-red-600">
                            {{ form.errors.allocation_method }}
                        </p>
                    </label>
                    <label class="block text-sm font-medium text-slate-700 md:col-span-2">
                        {{ $t("landed_cost.notes") }}
                        <input
                            v-model="form.notes"
                            type="text"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <p v-if="form.errors.notes" class="mt-1 text-sm text-red-600">
                            {{ form.errors.notes }}
                        </p>
                    </label>
                </div>

                <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                    <h2 class="text-base font-semibold">{{ $t("landed_cost.components") }}</h2>
                    <div
                        v-for="(component, index) in form.components"
                        :key="index"
                        class="mt-3 grid grid-cols-1 gap-3 rounded-lg border border-slate-200 p-3 sm:grid-cols-2 lg:grid-cols-[1fr_1fr_1fr_auto] lg:items-end"
                    >
                        <label class="block text-sm font-medium text-slate-700">
                            {{ $t("landed_cost.component_type") }}
                            <select
                                v-model="component.component_type"
                                class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                            >
                                <option
                                    v-for="type in props.componentTypes"
                                    :key="type"
                                    :value="type"
                                >
                                    {{ $t(`landed_cost.${type}`) }}
                                </option>
                            </select>
                            <p
                                v-if="componentError(index, 'component_type')"
                                class="mt-1 text-sm text-red-600"
                            >
                                {{ componentError(index, "component_type") }}
                            </p>
                        </label>
                        <label class="block text-sm font-medium text-slate-700">
                            {{ $t("landed_cost.amount") }} ({{ props.baseCurrency }})
                            <input
                                v-model="component.amount"
                                type="number"
                                min="0"
                                step="0.0001"
                                class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                            />
                            <p
                                v-if="componentError(index, 'amount')"
                                class="mt-1 text-sm text-red-600"
                            >
                                {{ componentError(index, "amount") }}
                            </p>
                        </label>
                        <label class="block text-sm font-medium text-slate-700">
                            {{ $t("landed_cost.description") }}
                            <input
                                v-model="component.description"
                                type="text"
                                class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                            />
                        </label>
                        <button
                            type="button"
                            class="rounded-lg border border-red-300 px-3 py-2 text-sm font-medium text-red-700 hover:bg-red-50"
                            @click="removeComponent(index)"
                        >
                            {{ $t("app.delete") }}
                        </button>
                    </div>
                    <button
                        type="button"
                        class="mt-3 text-sm font-medium text-cyan-700 hover:underline"
                        @click="addComponent"
                    >
                        {{ $t("landed_cost.add_component") }}
                    </button>
                    <p class="mt-2 text-sm">
                        {{ $t("landed_cost.total") }}:
                        <strong>{{ money(total, props.baseCurrency) }}</strong>
                    </p>
                    <p v-if="form.errors.components" class="mt-1 text-sm text-red-600">
                        {{ form.errors.components }}
                    </p>
                </div>

                <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                    <h2 class="text-base font-semibold">{{ $t("landed_cost.receipts") }}</h2>
                    <input
                        v-model="receiptSearch"
                        type="search"
                        :placeholder="$t('landed_cost.search_receipts')"
                        class="mt-3 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <label class="mt-2 flex items-center gap-2 text-sm text-slate-700">
                        <input v-model="showAllReceipts" type="checkbox" />
                        {{ $t("landed_cost.show_all_receipts") }}
                    </label>
                    <p v-if="visibleReceipts.length === 0" class="mt-3 text-sm text-slate-500">
                        {{
                            props.receipts.length === 0
                                ? $t("landed_cost.select_receipts")
                                : $t("landed_cost.no_receipts_match")
                        }}
                    </p>
                    <div
                        v-for="receipt in visibleReceipts"
                        :key="receipt.id"
                        class="mt-3 rounded-lg border border-slate-200 p-3"
                    >
                        <label class="flex items-center gap-2 text-sm font-medium text-slate-700">
                            <input
                                type="checkbox"
                                :checked="form.receipt_ids.includes(receipt.id)"
                                @change="toggleReceipt(receipt.id)"
                            />
                            {{ receipt.document_number }}
                            <span v-if="receipt.invoice_number" class="font-normal text-slate-500">
                                ({{ receipt.invoice_number }} — {{ receipt.currency }})
                            </span>
                            <span v-if="receipt.supplier_name" class="font-normal text-slate-500">
                                — {{ receipt.supplier_name }}
                            </span>
                            <span v-if="receipt.received_at" class="font-normal text-slate-500">
                                — {{ $datetime(receipt.received_at) }}
                            </span>
                        </label>
                        <ul class="mt-1 list-disc ps-6 text-sm text-slate-600">
                            <li v-for="line in receipt.lines" :key="line.id">
                                {{ line.product_name }} ({{ line.sku }}) —
                                {{ $t("landed_cost.quantity") }}: {{ line.base_quantity }} —
                                {{ $t("landed_cost.unit_cost") }}: {{ line.unit_cost }}
                            </li>
                        </ul>
                    </div>
                    <p v-if="form.errors.receipt_ids" class="mt-1 text-sm text-red-600">
                        {{ form.errors.receipt_ids }}
                    </p>
                </div>

                <div
                    v-if="preview.length > 0"
                    class="rounded-xl border border-slate-200 bg-white px-4 py-4"
                >
                    <h2 class="text-base font-semibold">
                        {{ $t("landed_cost.allocation_preview") }}
                    </h2>
                    <p class="mt-1 text-sm text-slate-500">
                        {{ $t("landed_cost.allocation_preview_note") }}
                    </p>
                    <p v-if="previewZeroBasis" class="mt-2 text-sm text-red-600">
                        {{ $t("landed_cost.allocation_preview_zero_basis") }}
                    </p>
                    <div class="mt-3 overflow-x-auto rounded-xl border border-slate-200">
                        <table class="w-full text-sm">
                            <thead>
                                <tr class="bg-slate-50 text-start">
                                    <th class="px-4 py-2 text-start font-medium text-slate-500">
                                        {{ $t("landed_cost.receipt") }}
                                    </th>
                                    <th class="px-4 py-2 text-start font-medium text-slate-500">
                                        {{ $t("landed_cost.product") }}
                                    </th>
                                    <th class="px-4 py-2 text-start font-medium text-slate-500">
                                        {{ $t("landed_cost.basis_value") }}
                                    </th>
                                    <th class="px-4 py-2 text-start font-medium text-slate-500">
                                        {{ $t("landed_cost.share") }}
                                    </th>
                                    <th class="px-4 py-2 text-start font-medium text-slate-500">
                                        {{ $t("landed_cost.allocated_amount") }}
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="(row, index) in preview"
                                    :key="index"
                                    class="border-t border-slate-200"
                                >
                                    <td class="px-4 py-2">{{ row.receipt_number }}</td>
                                    <td class="px-4 py-2">
                                        {{ row.product_name }} ({{ row.sku }})
                                    </td>
                                    <td class="px-4 py-2">{{ row.basis.toFixed(4) }}</td>
                                    <td class="px-4 py-2">{{ row.share.toFixed(2) }}%</td>
                                    <td class="px-4 py-2">
                                        {{ money(row.allocated, props.baseCurrency) }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="flex flex-wrap gap-3">
                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                    >
                        {{ $t("landed_cost.create") }}
                    </button>
                    <Link
                        :href="`/businesses/${props.business.id}/landed-cost`"
                        class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    >
                        {{ $t("landed_cost.back") }}
                    </Link>
                </div>
            </form>
        </div>
    </AppLayout>
</template>
