<script setup lang="ts">
import { computed, nextTick, onMounted, onUnmounted, reactive, ref, watch } from "vue";
import { useForm } from "@inertiajs/vue3";
import { trans } from "laravel-vue-i18n";
import { Copy, Plus, Search, Trash2 } from "lucide-vue-next";
import AppLayout from "../../../Layouts/AppLayout.vue";
import SalesFormErrors from "../../../Components/Sales/SalesFormErrors.vue";
import SalesStatusBadge from "../../../Components/Sales/SalesStatusBadge.vue";
import SalesTotalsBlock from "../../../Components/Sales/SalesTotalsBlock.vue";
import type { LookupProduct } from "../../../Components/Sales/salesTypes";
import { money, quantity as qtyText } from "../../../Components/Sales/salesFormat";

// Quotation form, rebuilt to the sales-invoice standard: sticky
// action bar, customer first (searchable, with the balance/credit
// strip), a labelled RTL line grid with live product search, a
// real auto-filled unit price that a user with `sales.edit_price`
// may type over (the negotiated price), line + invoice discounts
// as % or fixed amount, explained totals and Arabic inline
// errors. What a quotation is NOT: no payment panel, no
// warehouse, no stock deduction or reservation — the notice
// under the bar says so. All amounts are recomputed on the
// server; the pricing preview is display only, and an override
// is sent only when the price was typed by hand.
type DiscountType = "percent" | "amount";

type LineInput = {
    _uid: number;
    price_edited: boolean;
    sku: string;
    product_name: string;
    available_qty: string | null;
    lookup_price: string;
    product_id: number;
    variant_id: number | null;
    unit_id: number | null;
    unit_quantity: string;
    discount_type: DiscountType;
    discount_value: string;
    unit_price_override: string;
    is_tax_inclusive: boolean | null;
};

type StoredLine = {
    product_id: number;
    variant_id: number | null;
    unit_id: number | null;
    unit_quantity: string;
    unit_price: string;
    unit_price_override: string | null;
    discount_percent: string;
    discount_type: string | null;
    discount_amount: string;
    is_tax_inclusive: boolean;
    product: { id: number; name_ar: string; sku: string } | null;
    variant: { id: number; name: string } | null;
    unit: { id: number; name_ar: string } | null;
};

type PreviewLine = {
    product_id: number;
    variant_id: number | null;
    unit_id: number;
    unit_quantity: string;
    unit_price: string;
    line_total: string;
    tax: string;
    rate: string;
};

type PriceViolation = {
    type: string;
    line_index: number;
    product_name: string;
    effective_price?: string;
    average_cost?: string;
    discount_percent?: string;
    limit?: string;
};

type Preview = {
    price_list: { id: number; name: string };
    lines: PreviewLine[];
    gross_total: string;
    line_discount_total: string;
    invoice_discount_total: string;
    net_total: string;
    tax_total: string;
    total: string;
    warnings: PriceViolation[];
    violations: PriceViolation[];
    credit: {
        outstanding: string;
        limit: string;
        overdue_outstanding: string;
    } | null;
};

const props = defineProps<{
    business: { id: number; name: string };
    quotation: {
        id: number;
        document_number: string;
        status: string;
        customer_id: number;
        branch_id: number | null;
        salesperson_id: number | null;
        valid_until: string | null;
        discount_amount: string;
        invoice_discount_type: string | null;
        invoice_discount_value: string | null;
        is_tax_inclusive: boolean;
        notes: string | null;
        payment_terms?: string | null;
        delivery_terms?: string | null;
        lines: StoredLine[];
    } | null;
    customers: {
        id: number;
        name: string;
        code: string;
        phone: string | null;
        is_walk_in: boolean;
    }[];
    branches: { id: number; name_ar: string }[];
    salespeople: { id: number; name: string }[];
    products: { id: number; name_ar: string; sku: string }[];
    productUnits: {
        product_id: number;
        unit_id: number;
        unit_name: string;
        unit_role: string;
        conversion_factor: string;
    }[];
    productVariants: { id: number; product_id: number; name: string }[];
    canEditPrice?: boolean;
}>();

let nextUid = 1;

function trimDecimal(value: string): string {
    if (!value.includes(".")) {
        return value;
    }
    return value.replace(/0+$/, "").replace(/\.$/, "");
}

function storedLineToInput(line: StoredLine): LineInput {
    const discountType: DiscountType = line.discount_type === "amount" ? "amount" : "percent";
    const override = line.unit_price_override ?? "";
    return {
        _uid: nextUid++,
        price_edited: override !== "",
        sku: line.product?.sku ?? "",
        product_name: line.product?.name_ar ?? "",
        available_qty: null,
        lookup_price: line.unit_price ?? "",
        product_id: line.product_id,
        variant_id: line.variant_id,
        unit_id: line.unit_id,
        unit_quantity: trimDecimal(line.unit_quantity),
        discount_type: discountType,
        discount_value: trimDecimal(
            discountType === "amount" ? line.discount_amount : line.discount_percent,
        ),
        unit_price_override: override === "" ? "" : trimDecimal(override),
        is_tax_inclusive: line.is_tax_inclusive,
    };
}

function blankLine(): LineInput {
    return {
        _uid: nextUid++,
        price_edited: false,
        sku: "",
        product_name: "",
        available_qty: null,
        lookup_price: "",
        product_id: 0,
        variant_id: null,
        unit_id: null,
        unit_quantity: "1",
        discount_type: "percent",
        discount_value: "0",
        unit_price_override: "",
        is_tax_inclusive: null,
    };
}

// A quotation is for a named customer — default to the first
// non-walk-in customer, not عميل الكاش.
const defaultCustomerId =
    props.quotation?.customer_id ??
    props.customers.find((customer) => !customer.is_walk_in)?.id ??
    props.customers[0]?.id ??
    0;

const form = useForm({
    customer_id: defaultCustomerId,
    branch_id: props.quotation?.branch_id ?? null,
    salesperson_id: props.quotation?.salesperson_id ?? null,
    valid_until: props.quotation?.valid_until ?? "",
    invoice_discount_type: (props.quotation?.invoice_discount_type === "percent"
        ? "percent"
        : "amount") as DiscountType,
    invoice_discount_value: trimDecimal(
        props.quotation?.invoice_discount_value ?? props.quotation?.discount_amount ?? "0",
    ),
    is_tax_inclusive: props.quotation?.is_tax_inclusive ?? false,
    notes: props.quotation?.notes ?? "",
    payment_terms: props.quotation?.payment_terms ?? "",
    delivery_terms: props.quotation?.delivery_terms ?? "",
    approval: null as { approver_email: string; approver_password: string; reason: string } | null,
    lines: (props.quotation !== null
        ? props.quotation.lines.map(storedLineToInput)
        : [blankLine()]) as LineInput[],
});

// One line in backend shape: discount percent XOR amount, the
// override only when typed by hand, no UI-only field leaks.
function linePayload(line: LineInput): Record<string, unknown> {
    return {
        product_id: line.product_id,
        variant_id: line.variant_id,
        unit_id: line.unit_id,
        unit_quantity: line.unit_quantity,
        discount_type: line.discount_type,
        ...(line.discount_type === "percent"
            ? { discount_percent: line.discount_value === "" ? "0" : line.discount_value }
            : { discount_amount: line.discount_value === "" ? "0" : line.discount_value }),
        unit_price_override:
            line.price_edited && line.unit_price_override !== "" ? line.unit_price_override : null,
        is_tax_inclusive: line.is_tax_inclusive,
    };
}

form.transform((data) => ({
    customer_id: data.customer_id,
    branch_id: data.branch_id,
    salesperson_id: data.salesperson_id,
    valid_until: data.valid_until,
    invoice_discount_type: data.invoice_discount_type,
    invoice_discount_value: data.invoice_discount_value === "" ? "0" : data.invoice_discount_value,
    is_tax_inclusive: data.is_tax_inclusive,
    notes: data.notes,
    payment_terms: data.payment_terms === "" ? null : data.payment_terms,
    delivery_terms: data.delivery_terms === "" ? null : data.delivery_terms,
    approval: data.approval,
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

// --- Lines -----------------------------------------------------------

function unitsFor(productId: number) {
    return props.productUnits.filter((unit) => unit.product_id === productId);
}

function variantsFor(productId: number) {
    return props.productVariants.filter((variant) => variant.product_id === productId);
}

function baseUnitOf(productId: number) {
    const units = unitsFor(productId);
    return units.find((unit) => unit.unit_role === "base") ?? units[0];
}

function clearPriceOverride(line: LineInput): void {
    line.unit_price_override = "";
    line.price_edited = false;
}

function onProductChange(index: number): void {
    const line = form.lines[index];
    if (line === undefined) {
        return;
    }
    line.variant_id = null;
    line.unit_id = baseUnitOf(line.product_id)?.unit_id ?? null;
    // A typed price belonged to the previous product.
    clearPriceOverride(line);
}

function onLineOptionChange(index: number): void {
    const line = form.lines[index];
    if (line === undefined) {
        return;
    }
    // A different variant/unit has its own list price.
    clearPriceOverride(line);
    line.lookup_price = "";
}

function addLine(): void {
    form.lines.push(blankLine());
    void nextTick(() => focusLineSearch(form.lines.length - 1));
}

function duplicateLine(index: number): void {
    const line = form.lines[index];
    if (line === undefined) {
        return;
    }
    // Same product + variant is refused server-side; the copy is
    // a starting point for another variant/unit.
    form.lines.splice(index + 1, 0, { ...line, _uid: nextUid++ });
}

function removeLine(index: number): void {
    if (form.lines.length > 1) {
        form.lines.splice(index, 1);
    }
}

// The price cell shows a real value: the typed override when
// edited, otherwise the preview's unit price (falling back to
// the lookup/stored price before the preview lands).
function priceDisplay(index: number): string {
    const line = form.lines[index];
    if (line === undefined) {
        return "";
    }
    if (line.price_edited) {
        return line.unit_price_override;
    }
    const previewPrice = preview.value?.lines[index]?.unit_price;
    if (previewPrice !== undefined) {
        return trimDecimal(previewPrice);
    }
    return line.lookup_price !== "" ? trimDecimal(line.lookup_price) : "";
}

function onPriceInput(index: number, event: Event): void {
    const line = form.lines[index];
    if (line === undefined) {
        return;
    }
    const value = (event.target as HTMLInputElement).value;
    if (value.trim() === "") {
        clearPriceOverride(line);
    } else {
        line.unit_price_override = value;
        line.price_edited = true;
    }
    schedulePreview();
}

function quantityOverAvailable(line: LineInput): boolean {
    return (
        line.available_qty !== null &&
        line.unit_id === baseUnitOf(line.product_id)?.unit_id &&
        Number(line.unit_quantity || 0) > Number(line.available_qty)
    );
}

// --- Live product search (product-lookup endpoint) -------------------

const lineSearch = reactive<Record<number, string>>({});
const lineResults = reactive<Record<number, LookupProduct[]>>({});
const lineSearchOpen = reactive<Record<number, boolean>>({});
const lineSearchTimers: Record<number, ReturnType<typeof setTimeout>> = {};
const searchInputs = new Map<number, HTMLInputElement>();

function setSearchInput(uid: number, el: unknown): void {
    if (el instanceof HTMLInputElement) {
        searchInputs.set(uid, el);
    } else {
        searchInputs.delete(uid);
    }
}

function focusLineSearch(index: number): void {
    const line = form.lines[index];
    if (line !== undefined) {
        searchInputs.get(line._uid)?.focus();
    }
}

function lineQuery(line: LineInput): string {
    return lineSearch[line._uid] ?? line.product_name;
}

async function fetchProductSearch(index: number): Promise<LookupProduct[]> {
    const line = form.lines[index];
    if (line === undefined) {
        return [];
    }
    const query = (lineSearch[line._uid] ?? "").trim();
    if (query === "") {
        lineResults[line._uid] = [];
        lineSearchOpen[line._uid] = false;
        return [];
    }
    try {
        const response = await fetch(
            `/businesses/${props.business.id}/sales/invoices/product-lookup?q=${encodeURIComponent(query)}`,
            { headers: { Accept: "application/json" } },
        );
        const results = response.ok
            ? ((await response.json()) as { products: LookupProduct[] }).products
            : [];
        lineResults[line._uid] = results;
        lineSearchOpen[line._uid] = results.length > 0;
        return results;
    } catch {
        lineResults[line._uid] = [];
        lineSearchOpen[line._uid] = false;
        return [];
    }
}

function onLineSearchInput(index: number, event: Event): void {
    const line = form.lines[index];
    if (line === undefined) {
        return;
    }
    const value = (event.target as HTMLInputElement).value;
    lineSearch[line._uid] = value;
    if (value.trim() === "") {
        lineResults[line._uid] = [];
        lineSearchOpen[line._uid] = false;
        return;
    }
    if (lineSearchTimers[line._uid] !== undefined) {
        clearTimeout(lineSearchTimers[line._uid]);
    }
    lineSearchTimers[line._uid] = setTimeout(() => void fetchProductSearch(index), 250);
}

function onLineSearchBlur(line: LineInput): void {
    window.setTimeout(() => {
        lineSearchOpen[line._uid] = false;
        delete lineSearch[line._uid];
    }, 150);
}

function selectLineProduct(index: number, product: LookupProduct): void {
    const line = form.lines[index];
    if (line === undefined) {
        return;
    }
    line.product_id = product.id;
    line.product_name = product.name_ar;
    line.sku = product.sku;
    line.available_qty = product.available_qty;
    line.lookup_price = product.unit_price ?? "";
    lineSearch[line._uid] = product.name_ar;
    lineResults[line._uid] = [];
    lineSearchOpen[line._uid] = false;
    onProductChange(index);
    if (
        product.unit_id !== null &&
        unitsFor(product.id).some((unit) => unit.unit_id === product.unit_id)
    ) {
        line.unit_id = product.unit_id;
    }
    schedulePreview();
}

async function onLineSearchEnter(index: number): Promise<void> {
    const line = form.lines[index];
    if (line === undefined) {
        return;
    }
    const results = await fetchProductSearch(index);
    const query = (lineSearch[line._uid] ?? "").trim();
    const exact = results.find((product) => product.barcode !== null && product.barcode === query);
    if (exact !== undefined) {
        selectLineProduct(index, exact);
        return;
    }
    if (results.length === 1 && results[0] !== undefined) {
        selectLineProduct(index, results[0]);
    }
}

// --- Customer combobox ------------------------------------------------

const customerQuery = ref(
    props.customers.find((customer) => customer.id === form.customer_id)?.name ?? "",
);
const customerOpen = ref(false);

const filteredCustomers = computed(() => {
    const query = customerQuery.value.trim().toLowerCase();
    if (query === "") {
        return props.customers;
    }
    return props.customers.filter(
        (customer) =>
            customer.name.toLowerCase().includes(query) ||
            (customer.phone ?? "").toLowerCase().includes(query) ||
            customer.code.toLowerCase().includes(query),
    );
});

const selectedCustomer = computed(
    () => props.customers.find((customer) => customer.id === form.customer_id) ?? null,
);

function selectCustomer(customer: { id: number; name: string }): void {
    form.customer_id = customer.id;
    customerQuery.value = customer.name;
    customerOpen.value = false;
}

function onCustomerBlur(): void {
    window.setTimeout(() => {
        customerOpen.value = false;
        customerQuery.value = selectedCustomer.value?.name ?? "";
    }, 150);
}

// --- Pricing preview (display only) -----------------------------------

const preview = ref<Preview | null>(null);
const previewError = ref<string | null>(null);
const previewErrorText = ref<string | null>(null);
let previewTimer: ReturnType<typeof setTimeout> | null = null;

function csrfToken(): string {
    const match = document.cookie.split("; ").find((part) => part.startsWith("XSRF-TOKEN="));
    return match !== undefined ? decodeURIComponent(match.slice("XSRF-TOKEN=".length)) : "";
}

async function fetchPreview(): Promise<void> {
    if (
        form.lines.length === 0 ||
        form.lines.some((line) => line.product_id === 0 || line.unit_id === null)
    ) {
        preview.value = null;
        previewError.value = null;
        return;
    }
    try {
        const response = await fetch(`/businesses/${props.business.id}/sales/pricing/preview`, {
            method: "POST",
            headers: {
                "Content-Type": "application/json",
                Accept: "application/json",
                "X-XSRF-TOKEN": csrfToken(),
            },
            body: JSON.stringify({
                customer_id: form.customer_id,
                lines: form.lines.map(linePayload),
                invoice_discount_type: form.invoice_discount_type,
                invoice_discount_value:
                    form.invoice_discount_value === "" ? "0" : form.invoice_discount_value,
                is_tax_inclusive: form.is_tax_inclusive,
            }),
        });
        if (response.ok) {
            preview.value = (await response.json()) as Preview;
            previewError.value = null;
            previewErrorText.value = null;
        } else {
            preview.value = null;
            previewErrorText.value = await firstError(response);
        }
    } catch {
        preview.value = null;
        previewError.value = "sales.scan_error";
    }
}

async function firstError(response: Response): Promise<string> {
    try {
        const data = (await response.json()) as { errors?: Record<string, string[]> };
        const first = data.errors !== undefined ? Object.values(data.errors).flat()[0] : undefined;
        return first ?? trans("sales.scan_error");
    } catch {
        return trans("sales.scan_error");
    }
}

function schedulePreview(): void {
    if (previewTimer !== null) {
        clearTimeout(previewTimer);
    }
    previewTimer = setTimeout(() => void fetchPreview(), 400);
}

watch(
    [
        () => form.lines,
        () => form.customer_id,
        () => form.invoice_discount_type,
        () => form.invoice_discount_value,
        () => form.is_tax_inclusive,
    ],
    () => schedulePreview(),
    { deep: true },
);

// --- Approval + submit --------------------------------------------------

// A preview violation (floor / discount limit) needs a manager's
// login + reason before the quotation saves. One save only.
const approvalOpen = ref(false);
const approvalForm = ref({ approver_email: "", approver_password: "", reason: "" });

function submitApproval(): void {
    form.approval = { ...approvalForm.value };
    approvalOpen.value = false;
    submit();
}

function submit(): void {
    if (preview.value !== null && preview.value.violations.length > 0 && form.approval === null) {
        approvalOpen.value = true;
        return;
    }
    const options = {
        onError: () => {
            form.approval = null;
        },
    };
    if (props.quotation !== null) {
        form.put(
            `/businesses/${props.business.id}/sales/quotations/${props.quotation.id}`,
            options,
        );
    } else {
        form.post(`/businesses/${props.business.id}/sales/quotations`, options);
    }
}

// Keyboard: F2 focuses the first empty line's search, Ctrl+S saves.
function onKeydown(event: KeyboardEvent): void {
    if (approvalOpen.value) {
        return;
    }
    if (event.key === "F2") {
        event.preventDefault();
        const emptyIndex = form.lines.findIndex((line) => line.product_id === 0);
        focusLineSearch(emptyIndex >= 0 ? emptyIndex : form.lines.length - 1);
    } else if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === "s") {
        event.preventDefault();
        submit();
    }
}

onMounted(() => window.addEventListener("keydown", onKeydown));
onUnmounted(() => window.removeEventListener("keydown", onKeydown));

void fetchPreview();
</script>

<template>
    <AppLayout>
        <form class="mx-auto flex max-w-7xl flex-col gap-4" @submit.prevent="submit">
            <!-- Sticky action bar: title, status, grand total, save. -->
            <div
                class="sticky top-0 z-30 flex flex-wrap items-center gap-3 rounded-xl border border-slate-200 bg-white/95 px-4 py-3 shadow-sm backdrop-blur"
            >
                <h1 class="text-xl font-bold">
                    {{
                        props.quotation !== null
                            ? $t("sales_pages.edit_quotation")
                            : $t("sales_pages.create_quotation")
                    }}
                </h1>
                <SalesStatusBadge
                    :status="props.quotation?.status ?? 'draft'"
                    :label="$t(`sales.${props.quotation?.status ?? 'draft'}`)"
                />
                <span
                    v-if="props.quotation?.document_number"
                    class="text-sm text-slate-500"
                    dir="ltr"
                >
                    {{ props.quotation.document_number }}
                </span>
                <span class="ms-auto text-base font-bold">
                    {{ $t("sales.grand_total") }}: {{ money(preview?.total) }}
                </span>
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                >
                    {{ $t("sales_pages.save_quotation") }}
                </button>
            </div>

            <p class="rounded-xl bg-cyan-50 px-4 py-2 text-sm text-cyan-900">
                {{ $t("sales_pages.quotation_no_stock_note") }}
            </p>

            <SalesFormErrors :errors="form.errors" />

            <!-- Header: customer first, then branch / salesperson / validity / price list. -->
            <section class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <h2 class="mb-3 text-base font-semibold">{{ $t("sales.invoice_data") }}</h2>
                <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                    <div :class="labelClass">
                        <span>{{ $t("sales.customer") }}</span>
                        <div class="relative">
                            <Search
                                class="pointer-events-none absolute start-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400"
                            />
                            <input
                                v-model="customerQuery"
                                type="text"
                                :placeholder="$t('sales.customer_search_placeholder')"
                                :class="[inputClass, 'ps-9']"
                                @focus="customerOpen = true"
                                @blur="onCustomerBlur"
                            />
                            <ul
                                v-if="customerOpen && filteredCustomers.length > 0"
                                class="absolute z-20 mt-1 max-h-56 w-full overflow-auto rounded-lg border border-slate-300 bg-white shadow-lg"
                            >
                                <li v-for="customer in filteredCustomers" :key="customer.id">
                                    <button
                                        type="button"
                                        class="w-full px-3 py-2 text-start text-sm hover:bg-slate-50"
                                        @mousedown.prevent="selectCustomer(customer)"
                                    >
                                        {{ customer.name }}
                                        <span v-if="customer.is_walk_in" class="text-slate-500">
                                            ({{ $t("sales.walk_in_customer") }})
                                        </span>
                                        <span v-if="customer.code" class="text-slate-500" dir="ltr">
                                            · {{ customer.code }}
                                        </span>
                                        <span
                                            v-if="customer.phone"
                                            class="text-slate-500"
                                            dir="ltr"
                                        >
                                            · {{ customer.phone }}
                                        </span>
                                    </button>
                                </li>
                            </ul>
                        </div>
                        <p
                            v-if="fieldError('customer_id')"
                            class="text-sm font-normal text-red-700"
                        >
                            {{ fieldError("customer_id") }}
                        </p>
                        <!-- Balance / credit / overdue strip under the customer. -->
                        <p
                            v-if="preview?.credit"
                            class="flex flex-wrap gap-x-3 text-sm font-normal text-slate-600"
                        >
                            <span>
                                {{ $t("sales.customer_balance") }}:
                                <strong>{{ money(preview.credit.outstanding) }}</strong>
                            </span>
                            <span>
                                {{ $t("sales.credit_position_limit") }}:
                                {{ money(preview.credit.limit) }}
                            </span>
                            <span
                                v-if="Number(preview.credit.overdue_outstanding) > 0"
                                class="font-medium text-red-700"
                            >
                                {{ $t("sales.credit_position_overdue") }}:
                                {{ money(preview.credit.overdue_outstanding) }}
                            </span>
                        </p>
                    </div>

                    <label :class="labelClass">
                        {{ $t("sales.branch") }}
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
                        <span
                            v-if="fieldError('branch_id')"
                            class="text-sm font-normal text-red-700"
                        >
                            {{ fieldError("branch_id") }}
                        </span>
                    </label>

                    <label :class="labelClass">
                        {{ $t("sales.salesperson") }}
                        <select v-model="form.salesperson_id" :class="inputClass">
                            <option :value="null">—</option>
                            <option
                                v-for="person in props.salespeople"
                                :key="person.id"
                                :value="person.id"
                            >
                                {{ person.name }}
                            </option>
                        </select>
                        <span
                            v-if="fieldError('salesperson_id')"
                            class="text-sm font-normal text-red-700"
                        >
                            {{ fieldError("salesperson_id") }}
                        </span>
                    </label>

                    <label :class="labelClass">
                        {{ $t("sales.quotation_valid_until") }}
                        <input
                            v-model="form.valid_until"
                            type="date"
                            required
                            :class="inputClass"
                        />
                        <span
                            v-if="fieldError('valid_until')"
                            class="text-sm font-normal text-red-700"
                        >
                            {{ fieldError("valid_until") }}
                        </span>
                    </label>

                    <div :class="labelClass">
                        <span>{{ $t("sales.price_list") }}</span>
                        <span class="rounded-lg bg-slate-50 px-3 py-2 text-sm text-slate-600">
                            {{ preview?.price_list.name ?? "—" }}
                        </span>
                    </div>
                </div>
            </section>

            <!-- Lines grid. -->
            <section class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <div class="mb-3 flex flex-wrap items-center gap-3">
                    <h2 class="text-base font-semibold">{{ $t("sales.lines") }}</h2>
                    <span class="text-xs text-slate-500">{{ $t("sales.shortcuts_hint") }}</span>
                    <span class="ms-auto text-xs text-slate-500">
                        {{
                            form.is_tax_inclusive
                                ? $t("sales.tax_inclusive_hint")
                                : $t("sales.tax_exclusive_hint")
                        }}
                    </span>
                </div>
                <p v-if="fieldError('lines')" class="mb-2 text-sm text-red-700" role="alert">
                    {{ fieldError("lines") }}
                </p>

                <div class="overflow-x-auto">
                    <div class="lg:min-w-[1150px]">
                        <div
                            class="mb-1 hidden gap-2 px-2 text-xs font-semibold text-slate-500 lg:grid lg:grid-cols-[2rem_minmax(13rem,1fr)_7rem_6rem_7rem_8.5rem_10rem_6.5rem_8rem_4.5rem]"
                        >
                            <span>{{ $t("sales.line_number") }}</span>
                            <span>{{ $t("sales.item") }}</span>
                            <span>{{ $t("sales.unit") }}</span>
                            <span>{{ $t("sales.quantity") }}</span>
                            <span>{{ $t("sales.product_available") }}</span>
                            <span>{{ $t("sales.unit_price") }}</span>
                            <span>{{ $t("sales.line_discount") }}</span>
                            <span>{{ $t("sales.vat") }}</span>
                            <span>{{ $t("sales.line_total") }}</span>
                            <span>{{ $t("sales.actions") }}</span>
                        </div>

                        <div
                            v-for="(line, index) in form.lines"
                            :key="line._uid"
                            class="mb-2 rounded-lg border border-slate-200 px-2 py-2"
                        >
                            <div
                                class="grid grid-cols-2 items-start gap-2 lg:grid-cols-[2rem_minmax(13rem,1fr)_7rem_6rem_7rem_8.5rem_10rem_6.5rem_8rem_4.5rem]"
                            >
                                <span class="hidden pt-2 text-sm text-slate-500 lg:block">
                                    {{ index + 1 }}
                                </span>

                                <!-- Item search -->
                                <div class="col-span-2 lg:col-span-1">
                                    <span :class="cellLabelClass">{{ $t("sales.item") }}</span>
                                    <div class="relative">
                                        <Search
                                            class="pointer-events-none absolute start-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400"
                                        />
                                        <input
                                            :ref="(el) => setSearchInput(line._uid, el)"
                                            :value="lineQuery(line)"
                                            type="text"
                                            :placeholder="$t('sales.product_search_placeholder')"
                                            :class="[inputClass, 'ps-9']"
                                            @input="onLineSearchInput(index, $event)"
                                            @keydown.enter.prevent="void onLineSearchEnter(index)"
                                            @focus="
                                                () => {
                                                    if ((lineResults[line._uid] ?? []).length > 0) {
                                                        lineSearchOpen[line._uid] = true;
                                                    }
                                                }
                                            "
                                            @blur="onLineSearchBlur(line)"
                                        />
                                        <ul
                                            v-if="
                                                lineSearchOpen[line._uid] &&
                                                (lineResults[line._uid] ?? []).length > 0
                                            "
                                            class="absolute z-20 mt-1 max-h-64 w-full min-w-64 overflow-auto rounded-lg border border-slate-300 bg-white shadow-lg"
                                        >
                                            <li
                                                v-for="product in lineResults[line._uid]"
                                                :key="product.id"
                                            >
                                                <button
                                                    type="button"
                                                    class="w-full px-3 py-2 text-start text-sm hover:bg-slate-50"
                                                    @mousedown.prevent="
                                                        selectLineProduct(index, product)
                                                    "
                                                >
                                                    <span class="font-medium">
                                                        {{ product.name_ar }}
                                                    </span>
                                                    <span class="block text-xs text-slate-500">
                                                        <span dir="ltr">{{ product.sku }}</span>
                                                        <span v-if="product.barcode" dir="ltr">
                                                            · {{ product.barcode }}
                                                        </span>
                                                        <span v-if="product.unit_price !== null">
                                                            · {{ money(product.unit_price) }}
                                                        </span>
                                                        <span v-if="product.available_qty !== null">
                                                            · {{ $t("sales.product_available") }}:
                                                            {{ qtyText(product.available_qty) }}
                                                        </span>
                                                    </span>
                                                </button>
                                            </li>
                                        </ul>
                                    </div>
                                    <p
                                        v-if="line.sku"
                                        class="mt-0.5 text-xs text-slate-500"
                                        dir="ltr"
                                    >
                                        {{ line.sku }}
                                    </p>
                                    <p
                                        v-if="lineError(index, 'product_id')"
                                        class="text-sm text-red-700"
                                    >
                                        {{ lineError(index, "product_id") }}
                                    </p>
                                </div>

                                <!-- Unit -->
                                <div>
                                    <span :class="cellLabelClass">{{ $t("sales.unit") }}</span>
                                    <select
                                        v-model="line.unit_id"
                                        :class="inputClass"
                                        :aria-label="$t('sales.unit')"
                                        @change="onLineOptionChange(index)"
                                    >
                                        <option :value="null">—</option>
                                        <option
                                            v-for="unit in unitsFor(line.product_id)"
                                            :key="unit.unit_id"
                                            :value="unit.unit_id"
                                        >
                                            {{ unit.unit_name }}
                                        </option>
                                    </select>
                                    <p
                                        v-if="lineError(index, 'unit_id')"
                                        class="text-sm text-red-700"
                                    >
                                        {{ lineError(index, "unit_id") }}
                                    </p>
                                </div>

                                <!-- Quantity -->
                                <div>
                                    <span :class="cellLabelClass">{{ $t("sales.quantity") }}</span>
                                    <input
                                        v-model="line.unit_quantity"
                                        type="text"
                                        inputmode="decimal"
                                        :class="inputClass"
                                        :aria-label="$t('sales.quantity')"
                                    />
                                    <p
                                        v-if="lineError(index, 'unit_quantity')"
                                        class="text-sm text-red-700"
                                    >
                                        {{ lineError(index, "unit_quantity") }}
                                    </p>
                                </div>

                                <!-- Available (informational: a quotation holds no stock) -->
                                <div class="pt-0 lg:pt-2">
                                    <span :class="cellLabelClass">
                                        {{ $t("sales.product_available") }}
                                    </span>
                                    <span
                                        class="text-sm"
                                        :class="
                                            quantityOverAvailable(line)
                                                ? 'font-semibold text-red-700'
                                                : 'text-slate-600'
                                        "
                                    >
                                        {{ qtyText(line.available_qty) }}
                                    </span>
                                    <p
                                        v-if="quantityOverAvailable(line)"
                                        class="text-xs text-red-700"
                                    >
                                        {{ $t("sales.quantity_over_available") }}
                                    </p>
                                </div>

                                <!-- Unit price: real value, editable only with permission. -->
                                <div>
                                    <span :class="cellLabelClass">{{
                                        $t("sales.unit_price")
                                    }}</span>
                                    <input
                                        v-if="props.canEditPrice === true"
                                        :value="priceDisplay(index)"
                                        type="text"
                                        inputmode="decimal"
                                        :class="inputClass"
                                        :aria-label="$t('sales.unit_price')"
                                        @input="onPriceInput(index, $event)"
                                        @focus="($event.target as HTMLInputElement).select()"
                                    />
                                    <span v-else class="block px-1 pt-2 text-sm font-medium">
                                        {{
                                            money(
                                                preview?.lines[index]?.unit_price ??
                                                    (line.lookup_price === ""
                                                        ? null
                                                        : line.lookup_price),
                                            )
                                        }}
                                    </span>
                                    <p
                                        v-if="line.price_edited"
                                        class="mt-0.5 text-xs text-slate-500"
                                    >
                                        {{ $t("sales.manual_price") }}
                                    </p>
                                    <p
                                        v-if="lineError(index, 'unit_price_override')"
                                        class="text-sm text-red-700"
                                    >
                                        {{ lineError(index, "unit_price_override") }}
                                    </p>
                                </div>

                                <!-- Line discount value + %/amount toggle -->
                                <div>
                                    <span :class="cellLabelClass">
                                        {{ $t("sales.line_discount") }}
                                    </span>
                                    <div class="flex">
                                        <input
                                            v-model="line.discount_value"
                                            type="text"
                                            inputmode="decimal"
                                            :class="[inputClass, 'rounded-e-none']"
                                            :aria-label="$t('sales.line_discount')"
                                        />
                                        <div
                                            class="flex shrink-0 overflow-hidden rounded-e-lg border border-s-0 border-slate-300"
                                        >
                                            <button
                                                type="button"
                                                class="px-2 text-sm"
                                                :class="
                                                    line.discount_type === 'percent'
                                                        ? 'bg-slate-900 text-white'
                                                        : 'bg-white text-slate-600 hover:bg-slate-50'
                                                "
                                                :aria-label="$t('sales.discount_type_percent')"
                                                @click="line.discount_type = 'percent'"
                                            >
                                                {{ $t("sales.discount_percent_short") }}
                                            </button>
                                            <button
                                                type="button"
                                                class="px-2 text-sm"
                                                :class="
                                                    line.discount_type === 'amount'
                                                        ? 'bg-slate-900 text-white'
                                                        : 'bg-white text-slate-600 hover:bg-slate-50'
                                                "
                                                :aria-label="$t('sales.discount_type_amount')"
                                                @click="line.discount_type = 'amount'"
                                            >
                                                {{ $t("sales.discount_amount_short") }}
                                            </button>
                                        </div>
                                    </div>
                                    <p
                                        v-if="
                                            lineError(index, 'discount_percent') ||
                                            lineError(index, 'discount_amount')
                                        "
                                        class="text-sm text-red-700"
                                    >
                                        {{
                                            lineError(index, "discount_percent") ??
                                            lineError(index, "discount_amount")
                                        }}
                                    </p>
                                </div>

                                <!-- VAT rate (read-only, from preview) -->
                                <div class="pt-0 lg:pt-2">
                                    <span :class="cellLabelClass">{{ $t("sales.vat") }}</span>
                                    <span class="text-sm text-slate-600">
                                        <template v-if="preview?.lines[index]">
                                            {{ trimDecimal(preview.lines[index].rate) }}%
                                        </template>
                                        <template v-else>—</template>
                                    </span>
                                </div>

                                <!-- Line total -->
                                <div class="pt-0 lg:pt-2">
                                    <span :class="cellLabelClass">{{
                                        $t("sales.line_total")
                                    }}</span>
                                    <span class="text-sm font-bold">
                                        {{ money(preview?.lines[index]?.line_total) }}
                                    </span>
                                </div>

                                <!-- Duplicate / delete -->
                                <div class="flex gap-1 pt-0 lg:pt-1">
                                    <button
                                        type="button"
                                        class="rounded-lg border border-slate-300 p-2 text-slate-600 hover:bg-slate-50"
                                        :title="$t('sales.duplicate_line')"
                                        :aria-label="$t('sales.duplicate_line')"
                                        @click="duplicateLine(index)"
                                    >
                                        <Copy class="h-4 w-4" />
                                    </button>
                                    <button
                                        type="button"
                                        class="rounded-lg border border-slate-300 p-2 text-red-600 hover:bg-red-50 disabled:opacity-40"
                                        :title="$t('sales.delete_line')"
                                        :aria-label="$t('sales.delete_line')"
                                        :disabled="form.lines.length <= 1"
                                        @click="removeLine(index)"
                                    >
                                        <Trash2 class="h-4 w-4" />
                                    </button>
                                </div>
                            </div>

                            <!-- Sub-row: variant (labelled) + tax-inclusive per line. -->
                            <div
                                v-if="variantsFor(line.product_id).length > 0"
                                class="mt-2 flex flex-wrap items-end gap-3 border-t border-slate-100 pt-2"
                            >
                                <label :class="labelClass">
                                    {{ $t("sales.variant") }}
                                    <select
                                        v-model="line.variant_id"
                                        :class="[inputClass, 'w-48']"
                                        @change="onLineOptionChange(index)"
                                    >
                                        <option :value="null">—</option>
                                        <option
                                            v-for="variant in variantsFor(line.product_id)"
                                            :key="variant.id"
                                            :value="variant.id"
                                        >
                                            {{ variant.name }}
                                        </option>
                                    </select>
                                    <span
                                        v-if="lineError(index, 'variant_id')"
                                        class="text-sm font-normal text-red-700"
                                    >
                                        {{ lineError(index, "variant_id") }}
                                    </span>
                                </label>
                            </div>
                        </div>
                    </div>
                </div>

                <button
                    type="button"
                    class="mt-2 flex items-center gap-1.5 rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    @click="addLine"
                >
                    <Plus class="h-4 w-4" />
                    {{ $t("sales.add_line") }}
                </button>

                <p v-if="previewErrorText" class="mt-2 text-sm text-red-700" role="alert">
                    {{ previewErrorText }}
                </p>
                <p v-else-if="previewError" class="mt-2 text-sm text-red-700" role="alert">
                    {{ $t(previewError) }}
                </p>
                <p
                    v-for="warning in preview?.warnings ?? []"
                    :key="`warn-${warning.line_index}`"
                    class="mt-2 rounded bg-yellow-100 px-2 py-1 text-sm text-yellow-800"
                >
                    {{ $t("sales.below_cost_warning") }} — {{ warning.product_name }}
                </p>
                <p
                    v-if="preview !== null && preview.violations.length > 0"
                    class="mt-2 rounded bg-red-100 px-2 py-1 text-sm text-red-800"
                >
                    {{ $t("sales.price_approval_required") }}
                </p>
            </section>

            <!-- Discount + notes beside the explained totals. -->
            <div class="grid gap-4 lg:grid-cols-2">
                <section
                    class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-4"
                >
                    <div :class="labelClass">
                        <span>{{ $t("sales.invoice_discount") }}</span>
                        <div class="flex max-w-xs">
                            <input
                                v-model="form.invoice_discount_value"
                                type="text"
                                inputmode="decimal"
                                :class="[inputClass, 'rounded-e-none']"
                                :aria-label="$t('sales.invoice_discount')"
                            />
                            <div
                                class="flex shrink-0 overflow-hidden rounded-e-lg border border-s-0 border-slate-300"
                            >
                                <button
                                    type="button"
                                    class="px-2 text-sm"
                                    :class="
                                        form.invoice_discount_type === 'percent'
                                            ? 'bg-slate-900 text-white'
                                            : 'bg-white text-slate-600 hover:bg-slate-50'
                                    "
                                    :aria-label="$t('sales.discount_type_percent')"
                                    @click="form.invoice_discount_type = 'percent'"
                                >
                                    {{ $t("sales.discount_percent_short") }}
                                </button>
                                <button
                                    type="button"
                                    class="px-2 text-sm"
                                    :class="
                                        form.invoice_discount_type === 'amount'
                                            ? 'bg-slate-900 text-white'
                                            : 'bg-white text-slate-600 hover:bg-slate-50'
                                    "
                                    :aria-label="$t('sales.discount_type_amount')"
                                    @click="form.invoice_discount_type = 'amount'"
                                >
                                    {{ $t("sales.discount_amount_short") }}
                                </button>
                            </div>
                        </div>
                        <span
                            v-if="
                                fieldError('invoice_discount_value') ||
                                fieldError('invoice_discount_type')
                            "
                            class="text-sm font-normal text-red-700"
                        >
                            {{
                                fieldError("invoice_discount_value") ??
                                fieldError("invoice_discount_type")
                            }}
                        </span>
                    </div>

                    <label class="flex items-center gap-2 text-sm font-medium text-slate-700">
                        <input v-model="form.is_tax_inclusive" type="checkbox" />
                        {{ $t("sales.tax_inclusive") }}
                    </label>

                    <label :class="labelClass">
                        {{ $t("sales.payment_terms") }}
                        <textarea v-model="form.payment_terms" :class="inputClass" rows="2" />
                        <span
                            v-if="fieldError('payment_terms')"
                            class="text-sm font-normal text-red-700"
                        >
                            {{ fieldError("payment_terms") }}
                        </span>
                    </label>
                    <label :class="labelClass">
                        {{ $t("sales.delivery_terms") }}
                        <textarea v-model="form.delivery_terms" :class="inputClass" rows="2" />
                        <span
                            v-if="fieldError('delivery_terms')"
                            class="text-sm font-normal text-red-700"
                        >
                            {{ fieldError("delivery_terms") }}
                        </span>
                    </label>
                    <label :class="labelClass">
                        {{ $t("sales.notes") }}
                        <textarea v-model="form.notes" :class="inputClass" rows="3" />
                        <span v-if="fieldError('notes')" class="text-sm font-normal text-red-700">
                            {{ fieldError("notes") }}
                        </span>
                    </label>
                </section>

                <SalesTotalsBlock
                    v-if="preview"
                    :rows="[
                        { label: $t('sales_pages.before_discount'), value: preview.gross_total },
                        {
                            label: $t('sales.discount'),
                            value: -(
                                Number(preview.line_discount_total) +
                                Number(preview.invoice_discount_total)
                            ),
                        },
                        { label: $t('sales_pages.net'), value: preview.net_total },
                        { label: $t('sales.tax'), value: preview.tax_total },
                        { label: $t('sales.total'), value: preview.total, strong: true },
                    ]"
                    :note="
                        form.is_tax_inclusive
                            ? $t('sales.tax_inclusive')
                            : $t('sales_pages.tax_exclusive_note')
                    "
                />
                <div
                    v-else
                    class="rounded-xl border border-slate-200 bg-white px-4 py-4 text-sm text-slate-500"
                >
                    {{ $t("sales.grand_total") }}: —
                </div>
            </div>

            <!-- Manager approval modal (floor / discount-limit violation). -->
            <div
                v-if="approvalOpen"
                class="fixed inset-0 z-40 flex items-center justify-center bg-black/40 p-4"
            >
                <div class="flex w-full max-w-md flex-col gap-4 rounded-xl bg-white p-6">
                    <h2 class="text-base font-semibold">{{ $t("sales.price_approval_title") }}</h2>
                    <p class="text-sm text-slate-600">{{ $t("sales.price_approval_required") }}</p>
                    <label :class="labelClass">
                        {{ $t("sales.price_approval_approver") }}
                        <input
                            v-model="approvalForm.approver_email"
                            type="email"
                            required
                            :class="inputClass"
                        />
                    </label>
                    <label :class="labelClass">
                        {{ $t("sales.price_approval_password") }}
                        <input
                            v-model="approvalForm.approver_password"
                            type="password"
                            required
                            autocomplete="off"
                            :class="inputClass"
                        />
                    </label>
                    <label :class="labelClass">
                        {{ $t("sales.price_approval_reason") }}
                        <input
                            v-model="approvalForm.reason"
                            type="text"
                            required
                            :class="inputClass"
                        />
                    </label>
                    <div class="flex flex-wrap gap-2">
                        <button
                            type="button"
                            class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                            @click="submitApproval"
                        >
                            {{ $t("sales.price_approval_apply") }}
                        </button>
                        <button
                            type="button"
                            class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                            @click="approvalOpen = false"
                        >
                            {{ $t("app.actions.cancel") }}
                        </button>
                    </div>
                </div>
            </div>
        </form>
    </AppLayout>
</template>
