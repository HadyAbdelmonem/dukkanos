<script setup lang="ts">
import { computed, ref, watch } from "vue";
import { useForm } from "@inertiajs/vue3";
import { trans } from "laravel-vue-i18n";
import AppLayout from "../../../Layouts/AppLayout.vue";
import SalesPageHeader from "../../../Components/Sales/SalesPageHeader.vue";
import SalesFormErrors from "../../../Components/Sales/SalesFormErrors.vue";
import SalesTotalsBlock from "../../../Components/Sales/SalesTotalsBlock.vue";
import SalesProductSearch from "../../../Components/Sales/SalesProductSearch.vue";
import SalesEntitySearch from "../../../Components/Sales/SalesEntitySearch.vue";
import type { LookupProduct } from "../../../Components/Sales/salesTypes";
import { money } from "../../../Components/Sales/salesFormat";

// Sales order form (F8.8): one form for
// a create and a draft edit. Lines are
// dynamic rows; the unit select lists the
// chosen product's units (the base unit is
// the default), the variant select its
// variants. All amounts are recomputed on
// the server — the form never sends a
// price, a tax amount, or a total; the
// F8.1 pricing preview below is display
// only. The warehouse is the reservation
// warehouse at confirmation (optional —
// the fulfillment names one then). No
// cable rolls (the roll is picked at
// fulfillment), no last-price apply (the
// order's price is the agreed price).
// The walk-in customer is hidden: an
// advance is a liability owed to a named
// customer.
type LineInput = {
    product_id: number;
    variant_id: number | null;
    unit_id: number | null;
    unit_quantity: string;
    discount_type: "percent" | "amount";
    adjustment_direction: "discount" | "addition";
    discount_value: string;
    unit_price_override: string;
    price_edited: boolean;
    product_name: string;
    available_qty: string | null;
    is_tax_inclusive: boolean | null;
};

type StoredLine = {
    product_id: number;
    variant_id: number | null;
    unit_id: number | null;
    unit_quantity: string;
    discount_percent: string;
    discount_amount?: string | null;
    discount_type?: string | null;
    adjustment_direction?: string | null;
    unit_price_override?: string | null;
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
    // The business-level VAT default (business_settings.tax_inclusive).
    // A new document follows it; an existing one keeps its own flag.
    defaultTaxInclusive?: boolean;
    order: {
        id: number;
        customer_id: number;
        branch_id: number | null;
        salesperson_id: number | null;
        warehouse_id: number | null;
        delivery_date?: string | null;
        discount_amount: string;
        invoice_discount_type?: string | null;
        invoice_discount_value?: string | null;
        invoice_adjustment_direction?: string | null;
        is_tax_inclusive: boolean;
        notes: string | null;
        lines: StoredLine[];
    } | null;
    customers: {
        id: number;
        name: string;
        code: string;
        phone?: string | null;
        is_walk_in: boolean;
        credit_limit?: string | null;
        payment_terms_days?: number | null;
    }[];
    canEditPrice?: boolean;
    branches: { id: number; name_ar: string }[];
    salespeople: { id: number; name: string }[];
    warehouses: { id: number; name: string }[];
    products: { id: number; name_ar: string; sku: string }[];
    productUnits: {
        product_id: number;
        unit_id: number;
        unit_name: string;
        unit_role: string;
        conversion_factor: string;
    }[];
    productVariants: { id: number; product_id: number; name: string }[];
}>();

const orderCustomers = computed(() => props.customers.filter((customer) => !customer.is_walk_in));

const form = useForm({
    customer_id: props.order?.customer_id ?? orderCustomers.value[0]?.id ?? 0,
    branch_id: props.order?.branch_id ?? null,
    salesperson_id: props.order?.salesperson_id ?? null,
    warehouse_id: props.order?.warehouse_id ?? null,
    delivery_date: props.order?.delivery_date ? props.order.delivery_date.slice(0, 10) : "",
    invoice_discount_type: (props.order?.invoice_discount_type === "percent"
        ? "percent"
        : "amount") as "percent" | "amount",
    // Stored amounts are signed (negative = addition); the entered
    // value is unsigned and the direction travels separately, so an
    // order converted from a quotation keeps its زيادة on edit.
    invoice_discount_value: String(
        Math.abs(
            Number(props.order?.invoice_discount_value ?? props.order?.discount_amount ?? "0"),
        ),
    ),
    invoice_adjustment_direction: (props.order?.invoice_adjustment_direction === "addition"
        ? "addition"
        : "discount") as "discount" | "addition",
    is_tax_inclusive: props.order?.is_tax_inclusive ?? props.defaultTaxInclusive ?? false,
    notes: props.order?.notes ?? "",
    approval: null as { approver_email: string; approver_password: string; reason: string } | null,
    lines: (props.order !== null
        ? props.order.lines.map((line) => ({
              product_id: line.product_id,
              variant_id: line.variant_id,
              unit_id: line.unit_id,
              unit_quantity: line.unit_quantity,
              discount_type: line.discount_type === "amount" ? "amount" : "percent",
              adjustment_direction:
                  line.adjustment_direction === "addition" ? "addition" : "discount",
              discount_value:
                  line.discount_type === "amount"
                      ? String(Math.abs(Number(line.discount_amount ?? "0")))
                      : line.discount_percent,
              unit_price_override: line.unit_price_override ?? "",
              price_edited: Boolean(line.unit_price_override),
              product_name: line.product?.name_ar ?? "",
              available_qty: null,
              is_tax_inclusive: line.is_tax_inclusive,
          }))
        : [
              {
                  product_id: 0,
                  variant_id: null,
                  unit_id: null,
                  unit_quantity: "1",
                  discount_type: "percent",
                  adjustment_direction: "discount",
                  discount_value: "0",
                  unit_price_override: "",
                  price_edited: false,
                  product_name: "",
                  available_qty: null,
                  is_tax_inclusive: null,
              },
          ]) as LineInput[],
});

// Clean payload: discount percent XOR amount, override only
// when typed by hand, no UI-only fields.
function linePayload(line: LineInput): Record<string, unknown> {
    return {
        product_id: line.product_id,
        variant_id: line.variant_id,
        unit_id: line.unit_id,
        unit_quantity: line.unit_quantity,
        discount_type: line.discount_type,
        adjustment_direction: line.adjustment_direction,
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
    warehouse_id: data.warehouse_id,
    delivery_date: data.delivery_date === "" ? null : data.delivery_date,
    invoice_discount_type: data.invoice_discount_type,
    invoice_discount_value: data.invoice_discount_value === "" ? "0" : data.invoice_discount_value,
    invoice_adjustment_direction: data.invoice_adjustment_direction,
    is_tax_inclusive: data.is_tax_inclusive,
    notes: data.notes,
    approval: data.approval,
    lines: data.lines.map(linePayload),
}));

const selectedCustomer = computed(
    () => orderCustomers.value.find((customer) => customer.id === form.customer_id) ?? null,
);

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

// Live search pick (Phase B2): the lookup endpoint returns the base
// unit; keep it only if it is one of this product's units.
function onProductPicked(index: number, product: LookupProduct): void {
    const line = form.lines[index];
    if (line === undefined) {
        return;
    }
    line.product_id = product.id;
    line.product_name = product.name_ar;
    line.available_qty = product.available_qty;
    line.variant_id = null;
    line.unit_id =
        product.unit_id !== null &&
        unitsFor(product.id).some((unit) => unit.unit_id === product.unit_id)
            ? product.unit_id
            : (baseUnitOf(product.id)?.unit_id ?? null);
}

function fieldError(key: string): string | undefined {
    return (form.errors as Record<string, string | undefined>)[key];
}

function addLine(): void {
    form.lines.push({
        product_id: 0,
        variant_id: null,
        unit_id: null,
        unit_quantity: "1",
        discount_type: "percent",
        adjustment_direction: "discount",
        discount_value: "0",
        unit_price_override: "",
        price_edited: false,
        product_name: "",
        available_qty: null,
        is_tax_inclusive: null,
    });
}

function removeLine(index: number): void {
    if (form.lines.length > 1) {
        form.lines.splice(index, 1);
    }
}

// The pricing preview (F8.1): display
// only, debounced after every change. A
// line without a unit cannot be priced,
// so the preview waits for one. No
// warehouse is sent — the below-cost
// check is skipped at order time (nothing
// is issued); the floor and discount-limit
// rules still apply.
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
                invoice_adjustment_direction: form.invoice_adjustment_direction,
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

// The server's first validation message
// (a price-floor refusal) instead of the
// generic scan error.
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
        () => form.invoice_discount_value,
        () => form.invoice_discount_type,
        () => form.invoice_adjustment_direction,
        () => form.is_tax_inclusive,
    ],
    () => schedulePreview(),
    { deep: true },
);

const estimatedTotal = computed(() => preview.value?.total ?? "—");

// Price protection (F8.8): a preview
// violation needs a manager's login +
// reason before the order saves. An
// approval covers one save only.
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
    if (props.order !== null) {
        form.put(`/businesses/${props.business.id}/sales/orders/${props.order.id}`);
    } else {
        form.post(`/businesses/${props.business.id}/sales/orders`);
    }
}

void fetchPreview();
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-6xl flex-col gap-6">
            <SalesPageHeader
                :title="
                    props.order !== null
                        ? $t('sales_pages.edit_order')
                        : $t('sales_pages.create_order')
                "
                :subtitle="$t('sales_pages.order_confirm_note')"
            />

            <form class="flex flex-col gap-4" novalidate @submit.prevent="submit">
                <SalesFormErrors :errors="form.errors" />
                <div class="flex flex-col gap-1 text-sm">
                    {{ $t("sales.customer") }}
                    <SalesEntitySearch
                        v-model="form.customer_id"
                        :placeholder="$t('sales.customer_search_placeholder')"
                        :options="
                            orderCustomers.map((customer) => ({
                                id: customer.id,
                                label: customer.name,
                                sublabel: customer.phone ?? customer.code,
                            }))
                        "
                    />
                    <span v-if="form.errors.customer_id" class="text-sm text-red-700">
                        {{ form.errors.customer_id }}
                    </span>
                    <p v-if="selectedCustomer" class="text-sm text-slate-600">
                        <template v-if="preview?.credit">
                            {{ $t("sales.customer_balance") }}:
                            {{ money(preview.credit.outstanding) }} ·
                            {{ $t("sales.credit_position_limit") }}:
                            {{ money(preview.credit.limit) }}
                        </template>
                        <template v-else-if="selectedCustomer.credit_limit">
                            {{ $t("sales.credit_position_limit") }}:
                            {{ money(selectedCustomer.credit_limit) }}
                        </template>
                        <template
                            v-if="
                                selectedCustomer.payment_terms_days !== null &&
                                selectedCustomer.payment_terms_days !== undefined
                            "
                        >
                            · {{ $t("sales.payment_terms") }}:
                            {{ selectedCustomer.payment_terms_days }}
                            {{ $t("sales.payment_terms_days") }}
                        </template>
                    </p>
                </div>

                <div class="flex flex-wrap gap-2">
                    <label class="flex flex-col gap-1 text-sm">
                        {{ $t("sales.branch") }}
                        <select
                            v-model="form.branch_id"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option :value="null">—</option>
                            <option
                                v-for="branch in props.branches"
                                :key="branch.id"
                                :value="branch.id"
                            >
                                {{ branch.name_ar }}
                            </option>
                        </select>
                        <span v-if="form.errors.branch_id" class="text-sm text-red-700">{{
                            form.errors.branch_id
                        }}</span>
                    </label>
                    <label class="flex flex-col gap-1 text-sm">
                        {{ $t("sales.salesperson") }}
                        <select
                            v-model="form.salesperson_id"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option :value="null">—</option>
                            <option
                                v-for="person in props.salespeople"
                                :key="person.id"
                                :value="person.id"
                            >
                                {{ person.name }}
                            </option>
                        </select>
                        <span v-if="form.errors.salesperson_id" class="text-sm text-red-700">{{
                            form.errors.salesperson_id
                        }}</span>
                    </label>
                    <label class="flex flex-col gap-1 text-sm">
                        {{ $t("sales.warehouse") }}
                        <select
                            v-model="form.warehouse_id"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option :value="null">—</option>
                            <option
                                v-for="warehouse in props.warehouses"
                                :key="warehouse.id"
                                :value="warehouse.id"
                            >
                                {{ warehouse.name }}
                            </option>
                        </select>
                        <span v-if="form.errors.warehouse_id" class="text-sm text-red-700">{{
                            form.errors.warehouse_id
                        }}</span>
                    </label>
                </div>

                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("sales.delivery_date") }}
                    <input
                        v-model="form.delivery_date"
                        type="date"
                        class="mt-1 w-48 rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <span v-if="form.errors.delivery_date" class="text-sm text-red-700">
                        {{ $date(form.errors.delivery_date) }}
                    </span>
                </label>

                <div
                    v-for="(line, index) in form.lines"
                    :key="index"
                    class="flex flex-wrap items-center gap-2 rounded-xl border border-slate-200 bg-white px-4 py-4"
                >
                    <SalesProductSearch
                        :business-id="props.business.id"
                        :warehouse-id="form.warehouse_id"
                        @select="onProductPicked(index, $event)"
                    />
                    <span v-if="line.product_id > 0" class="text-sm font-medium">
                        {{ line.product_name }}
                        <span v-if="line.available_qty !== null" class="text-slate-600">
                            · {{ $t("sales.available_in_warehouse") }}: {{ line.available_qty }}
                        </span>
                    </span>
                    <span
                        v-if="fieldError(`lines.${index}.product_id`)"
                        class="text-sm text-red-700"
                    >
                        {{ fieldError(`lines.${index}.product_id`) }}
                    </span>
                    <label class="flex flex-col gap-1 text-sm">
                        {{ $t("sales.variant") }}
                        <select
                            v-model="line.variant_id"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option :value="null">{{ $t("sales_pages.no_variant") }}</option>
                            <option
                                v-for="variant in variantsFor(line.product_id)"
                                :key="variant.id"
                                :value="variant.id"
                            >
                                {{ variant.name }}
                            </option>
                        </select>
                        <span
                            v-if="fieldError(`lines.${index}.variant_id`)"
                            class="text-sm text-red-700"
                        >
                            {{ fieldError(`lines.${index}.variant_id`) }}
                        </span>
                    </label>
                    <label class="flex flex-col gap-1 text-sm">
                        {{ $t("sales.unit") }}
                        <select
                            v-model="line.unit_id"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option :value="null">{{ $t("sales_pages.select_unit") }}</option>
                            <option
                                v-for="unit in unitsFor(line.product_id)"
                                :key="unit.unit_id"
                                :value="unit.unit_id"
                            >
                                {{ unit.unit_name }}
                            </option>
                        </select>
                        <span
                            v-if="fieldError(`lines.${index}.unit_id`)"
                            class="text-sm text-red-700"
                        >
                            {{ fieldError(`lines.${index}.unit_id`) }}
                        </span>
                    </label>
                    <label class="flex flex-col gap-1 text-sm">
                        {{ $t("sales.quantity") }}
                        <input
                            v-model="line.unit_quantity"
                            type="text"
                            inputmode="decimal"
                            class="w-20 rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <span
                            v-if="fieldError(`lines.${index}.unit_quantity`)"
                            class="text-sm text-red-700"
                        >
                            {{ fieldError(`lines.${index}.unit_quantity`) }}
                        </span>
                    </label>
                    <label class="flex flex-col gap-1 text-sm">
                        {{ $t("sales.unit_price") }}
                        <input
                            v-model="line.unit_price_override"
                            type="text"
                            inputmode="decimal"
                            :disabled="!props.canEditPrice"
                            :placeholder="
                                preview?.lines[index] ? preview.lines[index].unit_price : ''
                            "
                            class="w-24 rounded-lg border border-slate-300 px-3 py-2 text-sm disabled:opacity-50"
                            @input="line.price_edited = line.unit_price_override !== ''"
                        />
                        <span
                            v-if="fieldError(`lines.${index}.unit_price_override`)"
                            class="text-sm text-red-700"
                        >
                            {{ fieldError(`lines.${index}.unit_price_override`) }}
                        </span>
                    </label>
                    <label class="flex flex-col gap-1 text-sm">
                        {{ $t("sales.line_adjustment") }}
                        <span class="flex items-center gap-1">
                            <select
                                v-model="line.adjustment_direction"
                                class="rounded-lg border border-slate-300 px-2 py-2 text-sm"
                            >
                                <option value="discount">
                                    {{ $t("sales.adjustment_discount") }}
                                </option>
                                <option value="addition">
                                    {{ $t("sales.adjustment_addition") }}
                                </option>
                            </select>
                            <select
                                v-model="line.discount_type"
                                class="rounded-lg border border-slate-300 px-2 py-2 text-sm"
                            >
                                <option value="percent">
                                    {{ $t("sales.discount_type_percent") }}
                                </option>
                                <option value="amount">
                                    {{ $t("sales.discount_type_amount") }}
                                </option>
                            </select>
                            <input
                                v-model="line.discount_value"
                                type="text"
                                inputmode="decimal"
                                class="w-16 rounded-lg border border-slate-300 px-3 py-2 text-sm"
                            />
                        </span>
                        <span
                            v-if="
                                fieldError(`lines.${index}.discount_percent`) ||
                                fieldError(`lines.${index}.discount_amount`) ||
                                fieldError(`lines.${index}.discount_type`)
                            "
                            class="text-sm text-red-700"
                        >
                            {{
                                fieldError(`lines.${index}.discount_percent`) ??
                                fieldError(`lines.${index}.discount_amount`) ??
                                fieldError(`lines.${index}.discount_type`)
                            }}
                        </span>
                    </label>
                    <label class="flex items-center gap-1 text-sm">
                        <input v-model="line.is_tax_inclusive" type="checkbox" />
                        {{ $t("sales.tax_inclusive") }}
                    </label>
                    <span v-if="preview?.lines[index]" class="text-sm text-slate-600">
                        {{ $t("sales.unit_price") }}: {{ money(preview.lines[index].unit_price) }} ·
                        {{ $t("sales_pages.line_total") }}:
                        {{ money(preview.lines[index].line_total) }}
                    </span>
                    <button
                        type="button"
                        :aria-label="$t('sales_pages.remove_line')"
                        :title="$t('sales_pages.remove_line')"
                        @click="removeLine(index)"
                    >
                        ✕
                    </button>
                </div>
                <button
                    type="button"
                    class="self-start rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    @click="addLine"
                >
                    + {{ $t("app.actions.add_line") }}
                </button>

                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("sales.invoice_adjustment") }}
                    <span class="flex items-center gap-1">
                        <select
                            v-model="form.invoice_adjustment_direction"
                            class="rounded-lg border border-slate-300 px-2 py-2 text-sm"
                        >
                            <option value="discount">{{ $t("sales.adjustment_discount") }}</option>
                            <option value="addition">{{ $t("sales.adjustment_addition") }}</option>
                        </select>
                        <select
                            v-model="form.invoice_discount_type"
                            class="rounded-lg border border-slate-300 px-2 py-2 text-sm"
                        >
                            <option value="percent">{{ $t("sales.discount_type_percent") }}</option>
                            <option value="amount">{{ $t("sales.discount_type_amount") }}</option>
                        </select>
                        <input
                            v-model="form.invoice_discount_value"
                            type="text"
                            inputmode="decimal"
                            class="w-28 rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </span>
                    <span
                        v-if="
                            form.errors.invoice_discount_type ||
                            form.errors.invoice_discount_value ||
                            fieldError('invoice_discount_amount') ||
                            fieldError('invoice_discount_percent')
                        "
                        class="text-sm text-red-700"
                    >
                        {{
                            form.errors.invoice_discount_type ??
                            form.errors.invoice_discount_value ??
                            fieldError("invoice_discount_amount") ??
                            fieldError("invoice_discount_percent")
                        }}
                    </span>
                </label>
                <label class="flex items-center gap-2">
                    <input v-model="form.is_tax_inclusive" type="checkbox" />
                    {{ $t("sales.tax_inclusive") }}
                </label>
                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("sales.notes") }}
                    <textarea
                        v-model="form.notes"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        rows="2"
                    />
                    <span v-if="form.errors.notes" class="text-sm text-red-700">
                        {{ form.errors.notes }}
                    </span>
                </label>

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
                        { label: $t('sales.total'), value: estimatedTotal, strong: true },
                    ]"
                    :note="
                        form.is_tax_inclusive
                            ? $t('sales.tax_inclusive')
                            : $t('sales_pages.tax_exclusive_note')
                    "
                />
                <p v-if="previewErrorText" class="text-sm text-red-700">{{ previewErrorText }}</p>
                <p v-else-if="previewError" class="text-sm text-red-700">{{ $t(previewError) }}</p>
                <p
                    v-for="warning in preview?.warnings ?? []"
                    :key="`warn-${warning.line_index}`"
                    class="rounded bg-yellow-100 px-2 py-1 text-sm text-yellow-800"
                >
                    {{ $t("sales.below_cost_warning") }} — {{ warning.product_name }}
                </p>
                <p
                    v-if="preview !== null && preview.violations.length > 0"
                    class="rounded bg-red-100 px-2 py-1 text-sm text-red-800"
                >
                    {{ $t("sales.price_approval_required") }}
                </p>

                <button
                    type="submit"
                    :disabled="form.processing"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                >
                    {{ $t("sales_pages.save_order") }}
                </button>

                <div
                    v-if="approvalOpen"
                    class="fixed inset-0 flex items-center justify-center bg-black/40 p-4"
                >
                    <div class="flex w-full max-w-md flex-col gap-4 rounded-xl bg-white p-6">
                        <h2 class="text-base font-semibold">
                            {{ $t("sales.price_approval_title") }}
                        </h2>
                        <p class="text-sm text-slate-600">
                            {{ $t("sales.price_approval_required") }}
                        </p>
                        <label class="flex flex-col gap-1 text-sm">
                            {{ $t("sales.price_approval_approver") }}
                            <input
                                v-model="approvalForm.approver_email"
                                type="email"
                                required
                                class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                            />
                        </label>
                        <label class="flex flex-col gap-1 text-sm">
                            {{ $t("sales.price_approval_password") }}
                            <input
                                v-model="approvalForm.approver_password"
                                type="password"
                                required
                                autocomplete="off"
                                class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                            />
                        </label>
                        <label class="flex flex-col gap-1 text-sm">
                            {{ $t("sales.price_approval_reason") }}
                            <input
                                v-model="approvalForm.reason"
                                type="text"
                                required
                                class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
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
        </div>
    </AppLayout>
</template>
