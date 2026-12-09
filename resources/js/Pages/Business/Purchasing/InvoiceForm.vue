<script setup lang="ts">
import { computed, nextTick, onMounted, onUnmounted, reactive, ref, watch } from "vue";
import { router, useForm } from "@inertiajs/vue3";
import type { Page } from "@inertiajs/core";
import { trans } from "laravel-vue-i18n";
import { Copy, Plus, Search, Trash2 } from "lucide-vue-next";
import AppLayout from "../../../Layouts/AppLayout.vue";
import SalesFormErrors from "../../../Components/Sales/SalesFormErrors.vue";
import { money, quantity as qtyText } from "../../../Components/Sales/salesFormat";

// Purchase invoice form, rebuilt to the sales-invoice standard
// (Odoo vendor bill / ERPNext purchase invoice shape): sticky
// action bar, supplier first (searchable, with the outstanding /
// payment-terms strip and quick-add), a labelled RTL line grid
// with live product search by name/SKU/barcode, سعر الشراء
// auto-filled from the last purchase cost, line + invoice
// discounts as % or fixed amount, explained totals from the
// server pricing preview, and Arabic inline errors. There is no
// payment panel: the backend has no immediate-payment allocation
// on purchase creation, so نقدي/آجل is not invented here —
// payment stays on the posted invoice.
type DiscountType = "percent" | "amount";

type LineInput = {
    _uid: number;
    product_name: string;
    sku: string;
    available_qty: string | null;
    last_cost: string | null;
    product_id: number;
    variant_id: number | null;
    unit_id: number | null;
    unit_quantity: string;
    unit_cost: string;
    discount_type: DiscountType;
    discount_value: string;
};

type StoredLine = {
    product_id: number;
    variant_id: number | null;
    unit_id: number | null;
    unit_quantity: string;
    unit_cost: string;
    discount_amount: string;
    discount_type: string | null;
    discount_percent: string;
};

type LookupProduct = {
    id: number;
    sku: string;
    name_ar: string;
    name_en: string | null;
    barcode: string | null;
    unit_id: number | null;
    unit_name: string | null;
    available_qty: string | null;
    last_cost: string | null;
    average_cost: string | null;
};

type Preview = {
    lines: { tax_amount: string; tax_class: string; line_total: string; discount_amount: string }[];
    gross: string;
    line_discounts: string;
    invoice_discount: string;
    freight: string;
    tax_total: string;
    inventory_value: string;
    total: string;
    supplier_outstanding: string | null;
};

type Supplier = {
    id: number;
    name: string;
    code: string | null;
    phone: string | null;
    payment_terms_days: number | null;
};

const props = defineProps<{
    business: { id: number; name: string };
    invoice: {
        id: number;
        document_number: string;
        status: string;
        supplier_id: number;
        warehouse_id: number | null;
        branch_id: number | null;
        currency: string;
        exchange_rate: string;
        freight_amount: string;
        freight_allocation: string;
        discount_amount: string;
        discount_type: string | null;
        discount_value: string | null;
        supplier_invoice_number: string | null;
        supplier_invoice_date: string | null;
        due_date: string | null;
        is_tax_inclusive: boolean;
        notes: string | null;
        lines: StoredLine[];
    } | null;
    currencies: { code: string; name_ar: string; name_en: string; symbol: string }[];
    baseCurrency: string;
    suppliers: Supplier[];
    warehouses: { id: number; name: string }[];
    branches: { id: number; name_ar: string }[];
    products: { id: number; name_ar: string; sku: string }[];
    productUnits: {
        product_id: number;
        unit_id: number;
        unit_name: string;
        unit_role: string;
        conversion_factor: string;
    }[];
    productVariants: { id: number; product_id: number; name: string; sku: string | null }[];
}>();

let uid = 0;

function blankLine(): LineInput {
    uid += 1;
    return {
        _uid: uid,
        product_name: "",
        sku: "",
        available_qty: null,
        last_cost: null,
        product_id: 0,
        variant_id: null,
        unit_id: null,
        unit_quantity: "1",
        unit_cost: "",
        discount_type: "amount",
        discount_value: "0",
    };
}

function storedLine(line: StoredLine): LineInput {
    uid += 1;
    const product = props.products.find((row) => row.id === line.product_id);
    const type: DiscountType = line.discount_type === "percent" ? "percent" : "amount";
    return {
        _uid: uid,
        product_name: product?.name_ar ?? "",
        sku: product?.sku ?? "",
        available_qty: null,
        last_cost: null,
        product_id: line.product_id,
        variant_id: line.variant_id,
        unit_id: line.unit_id,
        unit_quantity: line.unit_quantity,
        unit_cost: line.unit_cost,
        discount_type: type,
        discount_value: type === "percent" ? line.discount_percent : line.discount_amount,
    };
}

const suppliers = ref<Supplier[]>([...props.suppliers]);

const form = useForm({
    supplier_id: props.invoice?.supplier_id ?? props.suppliers[0]?.id ?? 0,
    warehouse_id: props.invoice?.warehouse_id ?? props.warehouses[0]?.id ?? null,
    branch_id: props.invoice?.branch_id ?? null,
    currency: props.invoice?.currency ?? props.baseCurrency,
    exchange_rate: props.invoice?.exchange_rate ?? "",
    freight_amount: props.invoice?.freight_amount ?? "0",
    freight_allocation: props.invoice?.freight_allocation ?? "by_value",
    discount_type: (props.invoice?.discount_type === "percent"
        ? "percent"
        : "amount") as DiscountType,
    discount_value: props.invoice?.discount_value ?? props.invoice?.discount_amount ?? "0",
    supplier_invoice_number: props.invoice?.supplier_invoice_number ?? "",
    supplier_invoice_date: props.invoice?.supplier_invoice_date ?? "",
    due_date: props.invoice?.due_date ?? "",
    is_tax_inclusive: props.invoice?.is_tax_inclusive ?? false,
    notes: props.invoice?.notes ?? "",
    lines: (props.invoice !== null
        ? props.invoice.lines.map(storedLine)
        : [blankLine()]) as LineInput[],
});

function linePayload(line: LineInput) {
    return {
        product_id: line.product_id,
        variant_id: line.variant_id,
        unit_id: line.unit_id,
        unit_quantity: line.unit_quantity === "" ? "0" : line.unit_quantity,
        unit_cost: line.unit_cost === "" ? "0" : line.unit_cost,
        discount_type: line.discount_type,
        discount_percent: line.discount_type === "percent" ? line.discount_value || "0" : "0",
        discount_amount: line.discount_type === "amount" ? line.discount_value || "0" : "0",
    };
}

form.transform((data) => ({
    supplier_id: data.supplier_id,
    warehouse_id: data.warehouse_id,
    branch_id: data.branch_id,
    currency: data.currency,
    exchange_rate: data.exchange_rate === "" ? null : data.exchange_rate,
    freight_amount: data.freight_amount === "" ? "0" : data.freight_amount,
    freight_allocation: data.freight_allocation,
    discount_type: data.discount_type,
    discount_value: data.discount_value === "" ? "0" : data.discount_value,
    supplier_invoice_number:
        data.supplier_invoice_number === "" ? null : data.supplier_invoice_number,
    supplier_invoice_date: data.supplier_invoice_date === "" ? null : data.supplier_invoice_date,
    due_date: data.due_date === "" ? null : data.due_date,
    is_tax_inclusive: data.is_tax_inclusive,
    notes: data.notes,
    lines: data.lines.map(linePayload),
}));

function fieldError(key: string): string | undefined {
    return (form.errors as Record<string, string | undefined>)[key];
}

function lineError(index: number, field: string): string | undefined {
    return fieldError(`lines.${index}.${field}`);
}

const inputClass =
    "w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-cyan-600 focus:outline-none focus:ring-1 focus:ring-cyan-600";
const labelClass = "flex flex-col gap-1 text-sm font-medium text-slate-700";
const cellLabelClass = "mb-1 block text-xs font-medium text-slate-500 lg:hidden";

// --- Supplier combobox -------------------------------------------
const supplierQuery = ref("");
const supplierOpen = ref(false);

const selectedSupplier = computed(
    () => suppliers.value.find((row) => row.id === form.supplier_id) ?? null,
);

const filteredSuppliers = computed(() => {
    const q = supplierQuery.value.trim().toLowerCase();
    if (q === "") {
        return suppliers.value;
    }
    return suppliers.value.filter(
        (row) =>
            row.name.toLowerCase().includes(q) ||
            (row.code ?? "").toLowerCase().includes(q) ||
            (row.phone ?? "").includes(q),
    );
});

function pickSupplier(supplier: Supplier): void {
    form.supplier_id = supplier.id;
    supplierQuery.value = "";
    supplierOpen.value = false;
}

// Quick-add supplier (existing store endpoint, JSON answer).
const quickAddOpen = ref(false);
const quickAdd = reactive({ name: "", phone: "", payment_terms_days: "" });
const quickAddError = ref("");

function csrfToken(): string {
    const match = document.cookie.split("; ").find((part) => part.startsWith("XSRF-TOKEN="));
    return match !== undefined ? decodeURIComponent(match.slice("XSRF-TOKEN=".length)) : "";
}

async function submitQuickAdd(): Promise<void> {
    quickAddError.value = "";
    try {
        const response = await fetch(`/businesses/${props.business.id}/parties/suppliers`, {
            method: "POST",
            headers: {
                "Content-Type": "application/json",
                Accept: "application/json",
                "X-XSRF-TOKEN": csrfToken(),
            },
            body: JSON.stringify({
                name: quickAdd.name,
                phone: quickAdd.phone === "" ? null : quickAdd.phone,
                payment_terms_days:
                    quickAdd.payment_terms_days === "" ? null : Number(quickAdd.payment_terms_days),
            }),
        });
        const body = (await response.json()) as {
            supplier?: Supplier;
            errors?: Record<string, string[]>;
        };
        if (response.ok && body.supplier !== undefined) {
            suppliers.value.push(body.supplier);
            pickSupplier(body.supplier);
            quickAddOpen.value = false;
            quickAdd.name = "";
            quickAdd.phone = "";
            quickAdd.payment_terms_days = "";
        } else {
            quickAddError.value =
                Object.values(body.errors ?? {})[0]?.[0] ??
                trans("sales_pages.product_search_error");
        }
    } catch {
        quickAddError.value = trans("sales_pages.product_search_error");
    }
}

// --- Product search ----------------------------------------------
const searchQueries = reactive<Record<number, string>>({});
const searchResults = reactive<Record<number, LookupProduct[]>>({});
const searchOpen = reactive<Record<number, boolean>>({});
const searchTimers: Record<number, ReturnType<typeof setTimeout>> = {};

function unitsFor(productId: number) {
    return props.productUnits.filter((unit) => unit.product_id === productId);
}

function variantsFor(productId: number) {
    return props.productVariants.filter((variant) => variant.product_id === productId);
}

async function runSearch(index: number): Promise<void> {
    const query = (searchQueries[index] ?? "").trim();
    if (query === "") {
        searchResults[index] = [];
        return;
    }
    const params = new URLSearchParams({ q: query });
    if (form.warehouse_id !== null) {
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
    line.unit_id = product.unit_id;
    line.available_qty = product.available_qty;
    line.last_cost = product.last_cost;
    // Auto-fill سعر الشراء from the last purchase cost (per base
    // unit, and the picked unit is the base unit).
    if (product.last_cost !== null) {
        line.unit_cost = product.last_cost;
    } else if (product.average_cost !== null) {
        line.unit_cost = product.average_cost;
    }
    searchQueries[index] = "";
    searchOpen[index] = false;
    void fetchIntelligence(index);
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

function addLine(focus = true): void {
    form.lines.push(blankLine());
    if (focus) {
        void nextTick(() => focusSearch(form.lines.length - 1));
    }
}

function duplicateLine(index: number): void {
    const line = form.lines[index];
    if (line === undefined) {
        return;
    }
    uid += 1;
    form.lines.splice(index + 1, 0, { ...line, _uid: uid });
}

function removeLine(index: number): void {
    if (form.lines.length > 1) {
        form.lines.splice(index, 1);
    }
}

function focusSearch(index: number): void {
    document.querySelector<HTMLInputElement>(`[data-line-search="${index}"]`)?.focus();
}

// --- Price intelligence hint (existing endpoint) -----------------
type Intelligence = {
    summary: {
        last_from_supplier: { cost: string; date: string } | null;
        last_from_any: { cost: string; date: string } | null;
        lowest_12m: string | null;
        average_cost: string | null;
    };
    change_percent: string | null;
    flagged: boolean;
};

const intelligence = reactive<Record<number, Intelligence>>({});

async function fetchIntelligence(index: number): Promise<void> {
    const line = form.lines[index];
    if (line === undefined || line.product_id === 0 || form.supplier_id === 0) {
        return;
    }
    const params = new URLSearchParams({
        product_id: String(line.product_id),
        supplier_id: String(form.supplier_id),
        cost: line.unit_cost || "0",
    });
    if (line.variant_id !== null) {
        params.set("variant_id", String(line.variant_id));
    }
    try {
        const response = await fetch(
            `/businesses/${props.business.id}/purchasing/price-intelligence?${params.toString()}`,
        );
        if (response.ok) {
            intelligence[index] = (await response.json()) as Intelligence;
        }
    } catch {
        // Advisory only; never blocks the form.
    }
}

// --- Server preview totals ---------------------------------------
const preview = ref<Preview | null>(null);
let previewTimer: ReturnType<typeof setTimeout> | undefined;

async function fetchPreview(): Promise<void> {
    if (
        form.supplier_id === 0 ||
        form.lines.some((line) => line.product_id === 0 || Number(line.unit_quantity || 0) <= 0)
    ) {
        preview.value = null;
        return;
    }
    try {
        const response = await fetch(
            `/businesses/${props.business.id}/purchasing/invoices/pricing-preview`,
            {
                method: "POST",
                headers: {
                    "Content-Type": "application/json",
                    Accept: "application/json",
                    "X-XSRF-TOKEN": csrfToken(),
                },
                body: JSON.stringify({
                    supplier_id: form.supplier_id,
                    warehouse_id: form.warehouse_id,
                    branch_id: form.branch_id,
                    currency: form.currency,
                    freight_amount: form.freight_amount === "" ? "0" : form.freight_amount,
                    freight_allocation: form.freight_allocation,
                    discount_type: form.discount_type,
                    discount_value: form.discount_value === "" ? "0" : form.discount_value,
                    is_tax_inclusive: form.is_tax_inclusive,
                    lines: form.lines.map(linePayload),
                }),
            },
        );
        preview.value = response.ok ? ((await response.json()) as Preview) : null;
    } catch {
        preview.value = null;
    }
}

watch(
    () => [
        form.supplier_id,
        form.warehouse_id,
        form.freight_amount,
        form.freight_allocation,
        form.discount_type,
        form.discount_value,
        form.is_tax_inclusive,
        JSON.stringify(form.lines.map(linePayload)),
    ],
    () => {
        clearTimeout(previewTimer);
        previewTimer = setTimeout(() => void fetchPreview(), 400);
    },
    { immediate: true },
);

const clientTotal = computed(() => {
    const net = form.lines.reduce((sum, line) => {
        const gross = Number(line.unit_quantity || 0) * Number(line.unit_cost || 0);
        const discount =
            line.discount_type === "percent"
                ? (gross * Number(line.discount_value || 0)) / 100
                : Number(line.discount_value || 0);
        return sum + gross - discount;
    }, 0);
    const invoiceDiscount =
        form.discount_type === "percent"
            ? (net * Number(form.discount_value || 0)) / 100
            : Number(form.discount_value || 0);
    return net - invoiceDiscount + Number(form.freight_amount || 0);
});

const grandTotal = computed(() =>
    preview.value !== null ? Number(preview.value.total) : clientTotal.value,
);

function lineClientTotal(line: LineInput): number {
    const gross = Number(line.unit_quantity || 0) * Number(line.unit_cost || 0);
    const discount =
        line.discount_type === "percent"
            ? (gross * Number(line.discount_value || 0)) / 100
            : Number(line.discount_value || 0);
    return gross - discount;
}

// --- Submit --------------------------------------------------------
function submit(postAfter = false): void {
    const options = {
        onSuccess: (page: Page) => {
            const saved = page.props.invoice as { id: number } | undefined;
            if (postAfter && saved !== undefined) {
                router.post(
                    `/businesses/${props.business.id}/purchasing/invoices/${saved.id}/post`,
                    { idempotency_key: crypto.randomUUID() },
                );
            }
        },
    };
    if (props.invoice !== null) {
        form.put(
            `/businesses/${props.business.id}/purchasing/invoices/${props.invoice.id}`,
            options,
        );
    } else {
        form.post(`/businesses/${props.business.id}/purchasing/invoices`, options);
    }
}

function onKeydown(event: KeyboardEvent): void {
    if (event.key === "F2") {
        event.preventDefault();
        const index = form.lines.findIndex((line) => line.product_id === 0);
        focusSearch(index === -1 ? form.lines.length - 1 : index);
    } else if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === "s") {
        event.preventDefault();
        submit(false);
    } else if ((event.ctrlKey || event.metaKey) && event.key === "Enter") {
        event.preventDefault();
        submit(true);
    }
}

onMounted(() => window.addEventListener("keydown", onKeydown));
onUnmounted(() => window.removeEventListener("keydown", onKeydown));
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-6xl flex-col gap-4">
            <!-- Sticky bar -->
            <div
                class="sticky top-0 z-20 flex flex-wrap items-center gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3 shadow-sm"
            >
                <h1 class="text-xl font-bold">
                    {{ props.invoice !== null ? $t("purchasing.edit") : $t("purchasing.create") }}
                </h1>
                <span
                    v-if="props.invoice !== null"
                    class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-600"
                >
                    {{ props.invoice.document_number }} · {{ $t("purchasing.draft") }}
                </span>
                <span class="ms-auto text-lg font-bold">
                    {{ $t("purchasing.total_amount") }}:
                    {{ money(grandTotal.toFixed(2), form.currency) }}
                </span>
                <button
                    type="button"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 disabled:opacity-50"
                    :disabled="form.processing"
                    @click="submit(false)"
                >
                    {{ $t("sales.save_as_draft") }}
                </button>
                <button
                    type="button"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                    :disabled="form.processing"
                    @click="submit(true)"
                >
                    {{ $t("sales.save_and_post") }}
                </button>
            </div>

            <SalesFormErrors :errors="form.errors" />
            <p v-if="fieldError('lines')" class="text-sm font-medium text-red-700">
                {{ fieldError("lines") }}
            </p>

            <form class="flex flex-col gap-4" @submit.prevent="submit(false)">
                <!-- Supplier first -->
                <section class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                    <div class="relative max-w-xl">
                        <label :class="labelClass">
                            {{ $t("purchasing.supplier") }}
                            <span class="relative">
                                <Search
                                    class="pointer-events-none absolute start-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400"
                                />
                                <input
                                    v-model="supplierQuery"
                                    type="text"
                                    :placeholder="
                                        selectedSupplier?.name ??
                                        $t('purchasing.supplier_search_placeholder')
                                    "
                                    :class="inputClass"
                                    class="ps-9"
                                    @focus="supplierOpen = true"
                                    @blur="supplierOpen = false"
                                />
                            </span>
                        </label>
                        <ul
                            v-if="supplierOpen && filteredSuppliers.length > 0"
                            class="absolute z-30 mt-1 max-h-64 w-full overflow-auto rounded-lg border border-slate-200 bg-white shadow-lg"
                        >
                            <li v-for="supplier in filteredSuppliers" :key="supplier.id">
                                <button
                                    type="button"
                                    class="flex w-full items-center justify-between px-3 py-2 text-start text-sm hover:bg-slate-50"
                                    @mousedown.prevent="pickSupplier(supplier)"
                                >
                                    <span class="font-medium">{{ supplier.name }}</span>
                                    <span class="text-xs text-slate-500">
                                        {{ supplier.code ?? "" }}
                                        {{ supplier.phone ?? "" }}
                                    </span>
                                </button>
                            </li>
                        </ul>
                        <p v-if="fieldError('supplier_id')" class="mt-1 text-xs text-red-700">
                            {{ fieldError("supplier_id") }}
                        </p>
                        <button
                            type="button"
                            class="mt-2 text-sm font-medium text-cyan-700 hover:underline"
                            @click="quickAddOpen = true"
                        >
                            {{ $t("purchasing.new_supplier") }}
                        </button>
                    </div>
                    <div
                        v-if="selectedSupplier !== null"
                        class="mt-3 flex flex-wrap gap-x-6 gap-y-1 rounded-lg bg-slate-50 px-3 py-2 text-sm text-slate-700"
                    >
                        <span v-if="selectedSupplier.code">
                            {{ selectedSupplier.code }}
                        </span>
                        <span v-if="selectedSupplier.phone">
                            {{ $t("purchasing.supplier_phone") }}: {{ selectedSupplier.phone }}
                        </span>
                        <span v-if="selectedSupplier.payment_terms_days !== null">
                            {{ $t("purchasing.payment_terms_days") }}:
                            {{ selectedSupplier.payment_terms_days }}
                        </span>
                        <span v-if="preview?.supplier_outstanding != null">
                            {{ $t("purchasing.supplier_outstanding") }}:
                            {{ money(preview.supplier_outstanding, form.currency) }}
                        </span>
                    </div>
                </section>

                <!-- Header -->
                <section class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                    <h2 class="mb-3 text-base font-bold">{{ $t("purchasing.invoice_data") }}</h2>
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        <label :class="labelClass">
                            {{ $t("purchasing.warehouse") }}
                            <select v-model="form.warehouse_id" :class="inputClass">
                                <option :value="null">—</option>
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
                            {{ $t("purchasing.branch") }}
                            <select v-model="form.branch_id" :class="inputClass">
                                <option :value="null">—</option>
                                <option
                                    v-for="branch in props.branches"
                                    :key="branch.id"
                                    :value="branch.id"
                                >
                                    {{ branch.name_ar }}
                                </option>
                            </select>
                        </label>
                        <label :class="labelClass">
                            {{ $t("purchasing.supplier_invoice_number") }}
                            <input
                                v-model="form.supplier_invoice_number"
                                type="text"
                                :class="inputClass"
                            />
                            <span
                                v-if="fieldError('supplier_invoice_number')"
                                class="text-xs text-red-700"
                            >
                                {{ fieldError("supplier_invoice_number") }}
                            </span>
                        </label>
                        <label :class="labelClass">
                            {{ $t("purchasing.supplier_invoice_date") }}
                            <input
                                v-model="form.supplier_invoice_date"
                                type="date"
                                :class="inputClass"
                            />
                        </label>
                        <label :class="labelClass">
                            {{ $t("purchasing.due_date") }}
                            <input v-model="form.due_date" type="date" :class="inputClass" />
                        </label>
                        <label :class="labelClass">
                            {{ $t("purchasing.currency") }}
                            <select v-model="form.currency" :class="inputClass">
                                <option
                                    v-for="currency in props.currencies"
                                    :key="currency.code"
                                    :value="currency.code"
                                >
                                    {{ currency.code }} — {{ currency.name_ar }}
                                </option>
                            </select>
                        </label>
                        <label :class="labelClass">
                            {{ $t("purchasing.exchange_rate") }}
                            <input
                                v-model="form.exchange_rate"
                                type="text"
                                inputmode="decimal"
                                :placeholder="$t('purchasing.exchange_rate_hint')"
                                :class="inputClass"
                            />
                        </label>
                        <label :class="labelClass">
                            {{ $t("purchasing.freight_amount") }}
                            <input
                                v-model="form.freight_amount"
                                type="text"
                                inputmode="decimal"
                                :class="inputClass"
                            />
                            <span v-if="fieldError('freight_amount')" class="text-xs text-red-700">
                                {{ fieldError("freight_amount") }}
                            </span>
                        </label>
                        <label :class="labelClass">
                            {{ $t("purchasing.freight_allocation") }}
                            <select v-model="form.freight_allocation" :class="inputClass">
                                <option value="by_value">{{ $t("purchasing.by_value") }}</option>
                                <option value="by_quantity">
                                    {{ $t("purchasing.by_quantity") }}
                                </option>
                            </select>
                        </label>
                        <label
                            class="flex items-center gap-2 pt-6 text-sm font-medium text-slate-700"
                        >
                            <input v-model="form.is_tax_inclusive" type="checkbox" />
                            {{ $t("purchasing.is_tax_inclusive") }}
                        </label>
                    </div>
                </section>

                <!-- Lines -->
                <section class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                    <h2 class="mb-3 text-base font-bold">{{ $t("purchasing.lines") }}</h2>
                    <div
                        class="mb-2 hidden gap-2 text-xs font-medium text-slate-500 lg:grid lg:grid-cols-[2.2fr_1fr_0.8fr_0.8fr_1fr_1.2fr_0.9fr_1fr_auto]"
                    >
                        <span>{{ $t("purchasing.product") }}</span>
                        <span>{{ $t("purchasing.unit") }}</span>
                        <span>{{ $t("purchasing.quantity") }}</span>
                        <span>{{ $t("purchasing.available") }}</span>
                        <span>{{ $t("purchasing.unit_cost") }}</span>
                        <span>{{ $t("purchasing.line_discount") }}</span>
                        <span>{{ $t("purchasing.tax_amount") }}</span>
                        <span>{{ $t("purchasing.line_total") }}</span>
                        <span>{{ $t("sales.actions") }}</span>
                    </div>

                    <div
                        v-for="(line, index) in form.lines"
                        :key="line._uid"
                        class="border-b border-slate-100 py-3 last:border-b-0"
                    >
                        <div
                            class="grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-[2.2fr_1fr_0.8fr_0.8fr_1fr_1.2fr_0.9fr_1fr_auto] lg:items-start"
                        >
                            <div class="relative">
                                <span :class="cellLabelClass">{{ $t("purchasing.product") }}</span>
                                <input
                                    v-model="searchQueries[index]"
                                    type="text"
                                    :data-line-search="index"
                                    :placeholder="
                                        line.product_id !== 0
                                            ? `${line.product_name} (${line.sku})`
                                            : $t('sales.product_search_placeholder')
                                    "
                                    :class="inputClass"
                                    @input="onSearchInput(index)"
                                    @focus="searchOpen[index] = true"
                                    @blur="searchOpen[index] = false"
                                    @keydown.enter.prevent="onSearchEnter(index)"
                                />
                                <ul
                                    v-if="
                                        searchOpen[index] && (searchResults[index]?.length ?? 0) > 0
                                    "
                                    class="absolute z-30 mt-1 max-h-72 w-full min-w-72 overflow-auto rounded-lg border border-slate-200 bg-white shadow-lg"
                                >
                                    <li v-for="product in searchResults[index]" :key="product.id">
                                        <button
                                            type="button"
                                            class="w-full px-3 py-2 text-start text-sm hover:bg-slate-50"
                                            @mousedown.prevent="pickProduct(index, product)"
                                        >
                                            <span class="font-medium">{{ product.name_ar }}</span>
                                            <span class="block text-xs text-slate-500">
                                                {{ product.sku }}
                                                <template v-if="product.barcode">
                                                    · {{ product.barcode }}
                                                </template>
                                                <template v-if="product.last_cost !== null">
                                                    · {{ $t("purchasing.last_cost") }}:
                                                    {{ money(product.last_cost, form.currency) }}
                                                </template>
                                                <template v-if="product.available_qty !== null">
                                                    · {{ $t("purchasing.available") }}:
                                                    {{ qtyText(product.available_qty) }}
                                                </template>
                                            </span>
                                        </button>
                                    </li>
                                </ul>
                                <p
                                    v-if="lineError(index, 'product_id')"
                                    class="mt-1 text-xs text-red-700"
                                >
                                    {{ lineError(index, "product_id") }}
                                </p>
                            </div>

                            <div>
                                <span :class="cellLabelClass">{{ $t("purchasing.unit") }}</span>
                                <select v-model="line.unit_id" :class="inputClass">
                                    <option :value="null">—</option>
                                    <option
                                        v-for="unit in unitsFor(line.product_id)"
                                        :key="unit.unit_id"
                                        :value="unit.unit_id"
                                    >
                                        {{ unit.unit_name }}
                                    </option>
                                </select>
                            </div>

                            <div>
                                <span :class="cellLabelClass">{{ $t("purchasing.quantity") }}</span>
                                <input
                                    v-model="line.unit_quantity"
                                    type="text"
                                    inputmode="decimal"
                                    :class="inputClass"
                                />
                                <p
                                    v-if="lineError(index, 'unit_quantity')"
                                    class="mt-1 text-xs text-red-700"
                                >
                                    {{ lineError(index, "unit_quantity") }}
                                </p>
                            </div>

                            <div class="px-1 py-2 text-sm text-slate-600">
                                <span :class="cellLabelClass">{{
                                    $t("purchasing.available")
                                }}</span>
                                {{
                                    line.available_qty !== null ? qtyText(line.available_qty) : "—"
                                }}
                            </div>

                            <div>
                                <span :class="cellLabelClass">{{
                                    $t("purchasing.unit_cost")
                                }}</span>
                                <input
                                    v-model="line.unit_cost"
                                    type="text"
                                    inputmode="decimal"
                                    :class="inputClass"
                                    @change="fetchIntelligence(index)"
                                />
                                <p
                                    v-if="line.last_cost !== null"
                                    class="mt-1 text-xs text-slate-500"
                                >
                                    {{ $t("purchasing.last_cost") }}:
                                    {{ money(line.last_cost, form.currency) }}
                                </p>
                                <p
                                    v-if="lineError(index, 'unit_cost')"
                                    class="mt-1 text-xs text-red-700"
                                >
                                    {{ lineError(index, "unit_cost") }}
                                </p>
                            </div>

                            <div>
                                <span :class="cellLabelClass">
                                    {{ $t("purchasing.line_discount") }}
                                </span>
                                <div class="flex gap-1">
                                    <input
                                        v-model="line.discount_value"
                                        type="text"
                                        inputmode="decimal"
                                        :class="inputClass"
                                    />
                                    <select
                                        v-model="line.discount_type"
                                        class="rounded-lg border border-slate-300 px-1 py-2 text-sm"
                                        :aria-label="$t('purchasing.line_discount')"
                                    >
                                        <option value="percent">
                                            {{ $t("sales.discount_percent_short") }}
                                        </option>
                                        <option value="amount">
                                            {{ $t("sales.discount_amount_short") }}
                                        </option>
                                    </select>
                                </div>
                            </div>

                            <div class="px-1 py-2 text-sm text-slate-600">
                                <span :class="cellLabelClass">{{
                                    $t("purchasing.tax_amount")
                                }}</span>
                                {{
                                    preview?.lines[index] !== undefined
                                        ? money(preview.lines[index].tax_amount, form.currency)
                                        : "—"
                                }}
                            </div>

                            <div class="px-1 py-2 text-sm font-medium">
                                <span :class="cellLabelClass">{{
                                    $t("purchasing.line_total")
                                }}</span>
                                {{
                                    money(
                                        preview?.lines[index]?.line_total ??
                                            lineClientTotal(line).toFixed(2),
                                        form.currency,
                                    )
                                }}
                            </div>

                            <div class="flex gap-1 py-1">
                                <button
                                    type="button"
                                    class="rounded-lg border border-slate-300 p-2 text-slate-600 hover:bg-slate-50"
                                    :title="$t('sales.duplicate_line')"
                                    @click="duplicateLine(index)"
                                >
                                    <Copy class="h-4 w-4" />
                                </button>
                                <button
                                    type="button"
                                    class="rounded-lg border border-red-300 p-2 text-red-700 hover:bg-red-50"
                                    :title="$t('sales.delete_line')"
                                    @click="removeLine(index)"
                                >
                                    <Trash2 class="h-4 w-4" />
                                </button>
                            </div>
                        </div>

                        <div v-if="variantsFor(line.product_id).length > 0" class="mt-2 max-w-sm">
                            <label :class="labelClass">
                                {{ $t("purchasing.variant") }}
                                <select v-model="line.variant_id" :class="inputClass">
                                    <option :value="null">—</option>
                                    <option
                                        v-for="variant in variantsFor(line.product_id)"
                                        :key="variant.id"
                                        :value="variant.id"
                                    >
                                        {{ variant.name }}
                                    </option>
                                </select>
                            </label>
                        </div>

                        <p
                            v-if="intelligence[index] !== undefined"
                            class="mt-2 text-xs"
                            :class="intelligence[index].flagged ? 'text-red-700' : 'text-slate-600'"
                        >
                            {{ $t("purchasing.last_from_supplier") }}:
                            {{ intelligence[index].summary.last_from_supplier?.cost ?? "—" }}
                            · {{ $t("purchasing.last_from_any") }}:
                            {{ intelligence[index].summary.last_from_any?.cost ?? "—" }}
                            · {{ $t("purchasing.lowest_12m") }}:
                            {{ intelligence[index].summary.lowest_12m ?? "—" }}
                            · {{ $t("purchasing.average_cost") }}:
                            {{ intelligence[index].summary.average_cost ?? "—" }}
                            <span v-if="intelligence[index].change_percent !== null">
                                · {{ $t("purchasing.price_change") }}:
                                {{ intelligence[index].change_percent }}%
                                <span v-if="intelligence[index].flagged">
                                    ({{ $t("purchasing.price_flagged") }})
                                </span>
                            </span>
                        </p>
                    </div>

                    <button
                        type="button"
                        class="mt-3 inline-flex items-center gap-1 rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                        @click="addLine()"
                    >
                        <Plus class="h-4 w-4" /> {{ $t("purchasing.add_line") }}
                    </button>
                </section>

                <!-- Totals + notes -->
                <section
                    class="grid grid-cols-1 gap-4 rounded-xl border border-slate-200 bg-white px-4 py-4 lg:grid-cols-2"
                >
                    <div>
                        <h2 class="mb-3 text-base font-bold">
                            {{ $t("purchasing.additional_data") }}
                        </h2>
                        <label :class="labelClass">
                            {{ $t("purchasing.notes") }}
                            <textarea v-model="form.notes" rows="3" :class="inputClass" />
                        </label>
                        <p class="mt-3 text-xs text-slate-500">
                            {{ $t("purchasing.shortcuts_hint") }}
                        </p>
                    </div>
                    <dl class="flex flex-col gap-2 text-sm">
                        <div class="flex items-center justify-between">
                            <dt>{{ $t("sales.gross_before_discount") }}</dt>
                            <dd>
                                {{ preview !== null ? money(preview.gross, form.currency) : "—" }}
                            </dd>
                        </div>
                        <div class="flex items-center justify-between">
                            <dt>{{ $t("sales.line_discounts_total") }}</dt>
                            <dd>
                                {{
                                    preview !== null
                                        ? money(preview.line_discounts, form.currency)
                                        : "—"
                                }}
                            </dd>
                        </div>
                        <div class="flex items-center justify-between gap-2">
                            <dt>{{ $t("purchasing.discount_amount") }}</dt>
                            <dd class="flex items-center gap-1">
                                <input
                                    v-model="form.discount_value"
                                    type="text"
                                    inputmode="decimal"
                                    class="w-28 rounded-lg border border-slate-300 px-2 py-1 text-sm"
                                />
                                <select
                                    v-model="form.discount_type"
                                    class="rounded-lg border border-slate-300 px-1 py-1 text-sm"
                                    :aria-label="$t('purchasing.discount_amount')"
                                >
                                    <option value="percent">
                                        {{ $t("sales.discount_percent_short") }}
                                    </option>
                                    <option value="amount">
                                        {{ $t("sales.discount_amount_short") }}
                                    </option>
                                </select>
                                <span v-if="preview !== null" class="text-slate-500">
                                    = {{ money(preview.invoice_discount, form.currency) }}
                                </span>
                            </dd>
                        </div>
                        <p v-if="fieldError('discount_value')" class="text-xs text-red-700">
                            {{ fieldError("discount_value") }}
                        </p>
                        <div class="flex items-center justify-between">
                            <dt>{{ $t("purchasing.freight_amount") }}</dt>
                            <dd>{{ money(form.freight_amount || "0", form.currency) }}</dd>
                        </div>
                        <div class="flex items-center justify-between">
                            <dt>{{ $t("purchasing.tax_total") }}</dt>
                            <dd>
                                {{
                                    preview !== null ? money(preview.tax_total, form.currency) : "—"
                                }}
                            </dd>
                        </div>
                        <div
                            class="flex items-center justify-between border-t border-slate-200 pt-2 text-base font-bold"
                        >
                            <dt>{{ $t("purchasing.total_amount") }}</dt>
                            <dd>{{ money(grandTotal.toFixed(2), form.currency) }}</dd>
                        </div>
                    </dl>
                </section>
            </form>

            <!-- Quick-add supplier modal -->
            <div
                v-if="quickAddOpen"
                class="fixed inset-0 z-40 flex items-center justify-center bg-slate-900/50 px-4"
            >
                <div class="w-full max-w-md rounded-xl bg-white px-4 py-4 shadow-xl">
                    <h2 class="mb-3 text-lg font-bold">
                        {{ $t("purchasing.new_supplier_title") }}
                    </h2>
                    <div class="flex flex-col gap-3">
                        <label :class="labelClass">
                            {{ $t("purchasing.supplier") }}
                            <input v-model="quickAdd.name" type="text" :class="inputClass" />
                        </label>
                        <label :class="labelClass">
                            {{ $t("purchasing.supplier_phone") }}
                            <input v-model="quickAdd.phone" type="text" :class="inputClass" />
                        </label>
                        <label :class="labelClass">
                            {{ $t("purchasing.payment_terms_days") }}
                            <input
                                v-model="quickAdd.payment_terms_days"
                                type="text"
                                inputmode="numeric"
                                :class="inputClass"
                            />
                        </label>
                        <p v-if="quickAddError !== ''" class="text-sm text-red-700">
                            {{ quickAddError }}
                        </p>
                        <div class="flex gap-2">
                            <button
                                type="button"
                                class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                                @click="submitQuickAdd"
                            >
                                {{ $t("app.save") }}
                            </button>
                            <button
                                type="button"
                                class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                                @click="quickAddOpen = false"
                            >
                                {{ $t("app.actions.cancel") }}
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
