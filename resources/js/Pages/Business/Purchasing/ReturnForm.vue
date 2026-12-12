<script setup lang="ts">
import { computed, reactive } from "vue";
import { useForm } from "@inertiajs/vue3";
import { Search } from "lucide-vue-next";
import AppLayout from "../../../Layouts/AppLayout.vue";
import SalesFormErrors from "../../../Components/Sales/SalesFormErrors.vue";
import { money, quantity as qtyText } from "../../../Components/Sales/salesFormat";

// Purchase return form (F7.5 + Batch C): created from a posted
// invoice (lines pre-filled with the returnable quantities) or
// without an invoice, or edited while draft. The returnable
// limit is shown beside each quantity, the SKU is shown, free
// lines pick the product by live search (invoice product-lookup),
// the supplier is locked when the return is linked to an
// invoice (and on edit, where the update request carries no
// supplier/warehouse), and an expected total is shown before
// saving. Cost/tax are never entered — the server takes them
// from the invoice line (or the average cost for a no-invoice
// return); the expected total mirrors that math as an estimate.
type LineInput = {
    purchase_invoice_line_id: number | null;
    product_id: number;
    variant_id: number | null;
    unit_id: number | null;
    unit_quantity: string;
    product_name: string;
    sku: string;
    variant_name: string | null;
    limit_base: string | null;
    cost_per_base: string | null;
    invoice_tax_amount: string | null;
    invoice_base_quantity: string | null;
    invoice_factor: string | null;
};
type StoredLine = {
    purchase_invoice_line_id: number | null;
    product_id: number;
    variant_id: number | null;
    unit_id: number | null;
    unit_quantity: string;
    cost_snapshot: string;
    product: { id: number; name_ar: string; sku: string } | null;
    variant: { id: number; name: string } | null;
};
type InvoiceLine = {
    id: number;
    product_id: number;
    variant_id: number | null;
    unit_id: number | null;
    unit_quantity: string;
    conversion_factor_snapshot: string;
    base_quantity: string;
    cost_snapshot: string;
    tax_amount: string;
    product: { id: number; name_ar: string; sku: string } | null;
    variant: { id: number; name: string } | null;
    unit: { id: number; name_ar: string } | null;
};
type LookupProduct = {
    id: number;
    sku: string;
    name_ar: string;
    barcode: string | null;
    unit_id: number | null;
    available_qty: string | null;
    last_cost: string | null;
    average_cost: string | null;
};

const props = defineProps<{
    business: { id: number; name: string };
    purchaseReturn: {
        id: number;
        supplier_id: number;
        warehouse_id: number;
        quarantine_warehouse_id: number | null;
        disposition: string;
        reason: string | null;
        supplier: { id: number; name: string } | null;
        lines: StoredLine[];
    } | null;
    invoice: {
        id: number;
        document_number: string;
        supplier_id: number;
        warehouse_id: number | null;
        supplier: { id: number; name: string } | null;
        lines: InvoiceLine[];
    } | null;
    returnable: Record<string, string>;
    stock: Record<string, string>;
    suppliers: { id: number; name: string }[];
    warehouses: { id: number; name: string; type: string }[];
    products: { id: number; name_ar: string; sku: string }[];
    productUnits: {
        product_id: number;
        unit_id: number;
        unit_name: string;
        unit_role: string;
        conversion_factor: string;
    }[];
}>();

const supplierLocked = computed(() => props.invoice !== null || props.purchaseReturn !== null);
const warehouseLocked = computed(() => props.purchaseReturn !== null);

function returnableBase(line: InvoiceLine): string {
    return props.returnable[`${line.product_id}:${line.variant_id ?? 0}`] ?? "0";
}

function invoiceLineFor(line: StoredLine): InvoiceLine | undefined {
    return props.invoice?.lines.find((row) => row.id === line.purchase_invoice_line_id);
}

const form = useForm({
    supplier_id: props.purchaseReturn?.supplier_id ?? props.invoice?.supplier_id ?? 0,
    warehouse_id:
        props.purchaseReturn?.warehouse_id ??
        props.warehouses.find((warehouse) => warehouse.id === props.invoice?.warehouse_id)?.id ??
        0,
    quarantine_warehouse_id: props.purchaseReturn?.quarantine_warehouse_id ?? null,
    disposition: props.purchaseReturn?.disposition ?? "restock",
    reason: props.purchaseReturn?.reason ?? "",
    lines: (props.purchaseReturn !== null
        ? props.purchaseReturn.lines.map((line) => {
              const invoiceLine = invoiceLineFor(line);
              return {
                  purchase_invoice_line_id: line.purchase_invoice_line_id,
                  product_id: line.product_id,
                  variant_id: line.variant_id,
                  unit_id: line.unit_id,
                  unit_quantity: line.unit_quantity,
                  product_name: line.product?.name_ar ?? "",
                  sku: line.product?.sku ?? "",
                  variant_name: line.variant?.name ?? null,
                  limit_base:
                      invoiceLine !== undefined
                          ? returnableBase(invoiceLine)
                          : (props.stock[`${line.product_id}:${line.variant_id ?? 0}`] ?? null),
                  cost_per_base: line.cost_snapshot,
                  invoice_tax_amount: invoiceLine?.tax_amount ?? null,
                  invoice_base_quantity: invoiceLine?.base_quantity ?? null,
                  invoice_factor: invoiceLine?.conversion_factor_snapshot ?? null,
              };
          })
        : (props.invoice?.lines ?? []).map((line) => {
              const factor = Number(line.conversion_factor_snapshot || 1);
              const left = Number(returnableBase(line));
              return {
                  purchase_invoice_line_id: line.id,
                  product_id: line.product_id,
                  variant_id: line.variant_id,
                  unit_id: line.unit_id,
                  unit_quantity: String(Math.floor((left / factor) * 1000) / 1000),
                  product_name: line.product?.name_ar ?? "",
                  sku: line.product?.sku ?? "",
                  variant_name: line.variant?.name ?? null,
                  limit_base: returnableBase(line),
                  cost_per_base: line.cost_snapshot,
                  invoice_tax_amount: line.tax_amount,
                  invoice_base_quantity: line.base_quantity,
                  invoice_factor: line.conversion_factor_snapshot,
              };
          })) as LineInput[],
});

form.transform((data) => ({
    supplier_id: data.supplier_id,
    warehouse_id: data.warehouse_id,
    quarantine_warehouse_id: data.quarantine_warehouse_id,
    disposition: data.disposition,
    reason: data.reason === "" ? null : data.reason,
    lines: data.lines.map((line) => ({
        purchase_invoice_line_id: line.purchase_invoice_line_id,
        product_id: line.product_id,
        variant_id: line.variant_id,
        unit_id: line.unit_id,
        unit_quantity: line.unit_quantity === "" ? "0" : line.unit_quantity,
    })),
}));

function fieldError(key: string): string | undefined {
    return (form.errors as Record<string, string | undefined>)[key];
}
function lineError(index: number, field: string): string | undefined {
    return fieldError(`lines.${index}.${field}`);
}
function unitsFor(productId: number) {
    return props.productUnits.filter((unit) => unit.product_id === productId);
}
function factorFor(line: LineInput): number {
    const row = props.productUnits.find(
        (unit) => unit.product_id === line.product_id && unit.unit_id === line.unit_id,
    );
    if (row !== undefined) {
        return Number(row.conversion_factor || 1);
    }
    return Number(line.invoice_factor || 1);
}
function limitDisplay(line: LineInput): string | null {
    if (line.limit_base === null) {
        return null;
    }
    return String(Math.floor((Number(line.limit_base) / factorFor(line)) * 1000) / 1000);
}
function lineExpectedTotal(line: LineInput): number {
    const baseQty = Number(line.unit_quantity || 0) * factorFor(line);
    const cost = Number(line.cost_per_base || 0) * baseQty;
    const invoiceBase = Number(line.invoice_base_quantity || 0);
    const tax =
        invoiceBase > 0 ? (Number(line.invoice_tax_amount || 0) * baseQty) / invoiceBase : 0;
    return cost + tax;
}
const expectedTotal = computed(() =>
    form.lines.reduce((sum, line) => sum + lineExpectedTotal(line), 0),
);

// Live product search for free lines (reuses the invoice lookup).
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
    const params = new URLSearchParams({ q: query });
    if (form.warehouse_id !== 0) {
        params.set("warehouse_id", String(form.warehouse_id));
    }
    if (form.supplier_id !== 0) {
        params.set("supplier_id", String(form.supplier_id));
    }
    try {
        const response = await fetch(
            `/businesses/${props.business.id}/purchasing/invoices/product-lookup?${params.toString()}`,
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
    line.product_name = product.name_ar;
    line.sku = product.sku;
    line.variant_id = null;
    line.variant_name = null;
    line.unit_id = product.unit_id;
    line.limit_base = product.available_qty;
    line.cost_per_base = product.average_cost ?? product.last_cost;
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
        purchase_invoice_line_id: null,
        product_id: 0,
        variant_id: null,
        unit_id: null,
        unit_quantity: "1",
        product_name: "",
        sku: "",
        variant_name: null,
        limit_base: null,
        cost_per_base: null,
        invoice_tax_amount: null,
        invoice_base_quantity: null,
        invoice_factor: null,
    });
}

const inputClass =
    "w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-cyan-600 focus:outline-none focus:ring-1 focus:ring-cyan-600 disabled:bg-slate-50 disabled:text-slate-500";
const labelClass = "flex flex-col gap-1 text-sm font-medium text-slate-700";

function submit(): void {
    if (props.purchaseReturn !== null) {
        form.put(`/businesses/${props.business.id}/purchasing/returns/${props.purchaseReturn.id}`);
    } else if (props.invoice !== null) {
        form.post(
            `/businesses/${props.business.id}/purchasing/returns?purchase_invoice_id=${props.invoice.id}`,
        );
    } else {
        form.post(`/businesses/${props.business.id}/purchasing/returns`);
    }
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-4xl flex-col gap-4">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">
                    {{
                        props.purchaseReturn !== null
                            ? $t("purchasing.edit_return")
                            : $t("purchasing.create_return")
                    }}
                </h1>
                <p v-if="props.invoice !== null" class="mt-1 text-sm text-slate-500">
                    {{ $t("purchasing.invoice") }}: {{ props.invoice.document_number }}
                </p>
            </div>

            <SalesFormErrors :errors="form.errors" />
            <p v-if="fieldError('lines')" class="text-sm font-medium text-red-700">
                {{ fieldError("lines") }}
            </p>

            <form class="flex flex-col gap-4" @submit.prevent="submit">
                <section class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <label :class="labelClass">
                            {{ $t("purchasing.supplier") }}
                            <select
                                v-model="form.supplier_id"
                                :disabled="supplierLocked"
                                :class="inputClass"
                            >
                                <option :value="0">{{ $t("purchasing.supplier") }}</option>
                                <option
                                    v-for="supplier in props.suppliers"
                                    :key="supplier.id"
                                    :value="supplier.id"
                                >
                                    {{ supplier.name }}
                                </option>
                            </select>
                            <span v-if="supplierLocked" class="text-xs font-normal text-slate-500">
                                {{ $t("purchasing.supplier_locked_to_invoice") }}
                            </span>
                            <span v-if="fieldError('supplier_id')" class="text-xs text-red-700">
                                {{ fieldError("supplier_id") }}
                            </span>
                        </label>
                        <label :class="labelClass">
                            {{ $t("purchasing.warehouse") }}
                            <select
                                v-model="form.warehouse_id"
                                :disabled="warehouseLocked"
                                :class="inputClass"
                            >
                                <option :value="0">{{ $t("purchasing.warehouse") }}</option>
                                <option
                                    v-for="warehouse in props.warehouses"
                                    :key="warehouse.id"
                                    :value="warehouse.id"
                                >
                                    {{ warehouse.name }}
                                </option>
                            </select>
                            <span v-if="fieldError('warehouse_id')" class="text-xs text-red-700">
                                {{ fieldError("warehouse_id") }}
                            </span>
                        </label>
                        <label :class="labelClass">
                            {{ $t("purchasing.disposition") }}
                            <select v-model="form.disposition" :class="inputClass">
                                <option value="restock">
                                    {{ $t("purchasing.disposition_restock") }}
                                </option>
                                <option value="damaged">
                                    {{ $t("purchasing.disposition_damaged") }}
                                </option>
                                <option value="quarantine">
                                    {{ $t("purchasing.disposition_quarantine") }}
                                </option>
                            </select>
                            <span v-if="fieldError('disposition')" class="text-xs text-red-700">
                                {{ fieldError("disposition") }}
                            </span>
                        </label>
                        <label v-if="form.disposition === 'quarantine'" :class="labelClass">
                            {{ $t("purchasing.quarantine_warehouse") }}
                            <select v-model="form.quarantine_warehouse_id" :class="inputClass">
                                <option :value="null">
                                    {{ $t("purchasing.quarantine_warehouse") }}
                                </option>
                                <option
                                    v-for="warehouse in props.warehouses.filter(
                                        (w) => w.type === 'quarantine',
                                    )"
                                    :key="warehouse.id"
                                    :value="warehouse.id"
                                >
                                    {{ warehouse.name }}
                                </option>
                            </select>
                            <span
                                v-if="fieldError('quarantine_warehouse_id')"
                                class="text-xs text-red-700"
                            >
                                {{ fieldError("quarantine_warehouse_id") }}
                            </span>
                        </label>
                        <label :class="[labelClass, 'sm:col-span-2']">
                            {{ $t("purchasing.reason") }}
                            <textarea v-model="form.reason" rows="2" :class="inputClass" />
                            <span v-if="fieldError('reason')" class="text-xs text-red-700">
                                {{ fieldError("reason") }}
                            </span>
                        </label>
                    </div>
                </section>

                <section class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                    <h2 class="mb-3 text-base font-bold">{{ $t("purchasing.lines") }}</h2>
                    <div class="flex flex-col gap-3">
                        <div
                            v-for="(line, index) in form.lines"
                            :key="index"
                            class="grid grid-cols-1 gap-3 rounded-lg border border-slate-200 p-3 sm:grid-cols-2 lg:grid-cols-[2fr_1fr_1fr_auto] lg:items-start"
                        >
                            <div :class="labelClass">
                                {{ $t("purchasing.product") }}
                                <p
                                    v-if="line.purchase_invoice_line_id !== null"
                                    class="rounded-lg bg-slate-50 px-3 py-2 text-sm font-medium text-slate-900"
                                >
                                    {{ line.product_name }}
                                    <span v-if="line.variant_name">— {{ line.variant_name }}</span>
                                    <span v-if="line.sku" class="text-xs text-slate-500">
                                        ({{ line.sku }})
                                    </span>
                                </p>
                                <span v-else class="relative">
                                    <Search
                                        class="pointer-events-none absolute start-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400"
                                    />
                                    <input
                                        v-model="searchQueries[index]"
                                        type="text"
                                        :placeholder="
                                            line.product_name !== ''
                                                ? `${line.product_name} (${line.sku})`
                                                : $t('purchasing.search_product_placeholder')
                                        "
                                        :class="inputClass"
                                        class="ps-9"
                                        @input="onSearchInput(index)"
                                        @focus="searchOpen[index] = true"
                                        @blur="searchOpen[index] = false"
                                        @keydown.enter.prevent="onSearchEnter(index)"
                                    />
                                    <ul
                                        v-if="
                                            searchOpen[index] &&
                                            (searchResults[index]?.length ?? 0) > 0
                                        "
                                        class="absolute z-30 mt-1 max-h-64 w-full overflow-auto rounded-lg border border-slate-200 bg-white shadow-lg"
                                    >
                                        <li
                                            v-for="product in searchResults[index]"
                                            :key="product.id"
                                        >
                                            <button
                                                type="button"
                                                class="flex w-full items-center justify-between px-3 py-2 text-start text-sm hover:bg-slate-50"
                                                @mousedown.prevent="pickProduct(index, product)"
                                            >
                                                <span class="font-medium">
                                                    {{ product.name_ar }}
                                                </span>
                                                <span class="text-xs text-slate-500">
                                                    {{ product.sku }}
                                                </span>
                                            </button>
                                        </li>
                                    </ul>
                                </span>
                                <span
                                    v-if="lineError(index, 'product_id')"
                                    class="text-xs text-red-700"
                                >
                                    {{ lineError(index, "product_id") }}
                                </span>
                            </div>
                            <label :class="labelClass">
                                {{ $t("purchasing.unit") }}
                                <select v-model="line.unit_id" :class="inputClass">
                                    <option :value="null">{{ $t("purchasing.unit") }}</option>
                                    <option
                                        v-for="unit in unitsFor(line.product_id)"
                                        :key="unit.unit_id"
                                        :value="unit.unit_id"
                                    >
                                        {{ unit.unit_name }}
                                    </option>
                                </select>
                                <span
                                    v-if="lineError(index, 'unit_id')"
                                    class="text-xs text-red-700"
                                >
                                    {{ lineError(index, "unit_id") }}
                                </span>
                            </label>
                            <label :class="labelClass">
                                {{ $t("purchasing.quantity") }}
                                <input
                                    v-model="line.unit_quantity"
                                    type="number"
                                    step="0.001"
                                    min="0"
                                    :class="inputClass"
                                />
                                <span
                                    v-if="limitDisplay(line) !== null"
                                    class="text-xs font-normal text-slate-500"
                                >
                                    {{ $t("purchasing.returnable_limit") }}:
                                    {{ qtyText(limitDisplay(line)) }}
                                </span>
                                <span class="text-xs font-normal text-slate-500">
                                    {{ $t("purchasing.line_total") }}:
                                    {{ money(lineExpectedTotal(line).toFixed(2)) }}
                                </span>
                                <span
                                    v-if="lineError(index, 'unit_quantity')"
                                    class="text-xs text-red-700"
                                >
                                    {{ lineError(index, "unit_quantity") }}
                                </span>
                            </label>
                            <button
                                type="button"
                                class="rounded-lg border border-red-300 px-3 py-2 text-sm font-medium text-red-700 hover:bg-red-50 lg:mt-6"
                                @click="form.lines.splice(index, 1)"
                            >
                                {{ $t("app.actions.remove") }}
                            </button>
                        </div>
                    </div>

                    <button
                        v-if="props.invoice === null"
                        type="button"
                        class="mt-3 rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                        @click="addLine"
                    >
                        {{ $t("purchasing.add_line") }}
                    </button>

                    <div
                        class="mt-4 flex flex-wrap items-baseline justify-between gap-2 rounded-lg bg-slate-50 px-3 py-2"
                    >
                        <span class="text-sm font-medium text-slate-700">
                            {{ $t("purchasing.expected_total") }}
                        </span>
                        <span class="text-lg font-bold text-slate-900">
                            {{ money(expectedTotal.toFixed(2)) }}
                        </span>
                    </div>
                    <p class="mt-1 text-xs text-slate-500">
                        {{ $t("purchasing.expected_total_note") }}
                    </p>
                </section>

                <button
                    type="submit"
                    class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                    :disabled="form.processing"
                >
                    {{ $t("app.save") }}
                </button>
            </form>
        </div>
    </AppLayout>
</template>
