<script setup lang="ts">
import { computed, ref, watch } from "vue";
import { useForm } from "@inertiajs/vue3";
import { trans } from "laravel-vue-i18n";
import AppLayout from "../../../Layouts/AppLayout.vue";
import SalesPageHeader from "../../../Components/Sales/SalesPageHeader.vue";
import SalesFormErrors from "../../../Components/Sales/SalesFormErrors.vue";
import { money, quantity } from "../../../Components/Sales/salesFormat";

// Sales return form (F8.9): one form for
// a create and a draft edit. Two modes:
// linked — pick a posted invoice and
// return part of its lines (the returnable
// quantity per line comes from the server,
// the value/cost/tax are recomputed there);
// no-invoice — pick products freely (needs
// the allow_unlinked policy + a reason +
// the sales.return_unlinked permission).
// The form never sends a value, a cost, a
// tax amount, or a total. A cable line can
// only be returned as damaged.
type InvoiceLineRow = {
    id: number;
    product_id: number;
    variant_id: number | null;
    unit_id: number | null;
    unit_quantity: string;
    base_quantity: string;
    line_total: string;
    tax_amount: string;
    cable_roll_id: number | null;
    returnable_base_quantity: string;
    product: { id: number; name_ar: string; sku: string } | null;
    variant: { id: number; name: string } | null;
    unit: { id: number; name_ar: string } | null;
};

type StoredLine = {
    product_id: number;
    variant_id: number | null;
    unit_id: number | null;
    unit_quantity: string;
    sales_invoice_line_id: number | null;
    product: { id: number; name_ar: string; sku: string } | null;
    variant: { id: number; name: string } | null;
    unit: { id: number; name_ar: string } | null;
};

type FreeRow = {
    product_id: number;
    variant_id: number | null;
    unit_id: number | null;
    unit_quantity: string;
};

const props = defineProps<{
    business: { id: number; name: string };
    salesReturn: {
        id: number;
        sales_invoice_id: number | null;
        customer_id: number;
        warehouse_id: number;
        quarantine_warehouse_id: number | null;
        disposition: string;
        reason: string | null;
        return_type: string;
        lines: StoredLine[];
    } | null;
    customers: { id: number; name: string; code: string; is_walk_in: boolean }[];
    warehouses: { id: number; name: string; warehouse_type: string }[];
    quarantineWarehouses: { id: number; name: string }[];
    postedInvoices: {
        id: number;
        document_number: string;
        customer_id: number;
        warehouse_id: number | null;
        total_amount: string;
        posted_at: string | null;
    }[];
    products: { id: number; name_ar: string; sku: string }[];
    productUnits: {
        product_id: number;
        unit_id: number;
        unit_name: string;
        unit_role: string;
        conversion_factor: string;
    }[];
    productVariants: { id: number; product_id: number; name: string }[];
    salesReturnPolicy: string | null;
}>();

const isEdit = props.salesReturn !== null;
const mode = ref<string>(props.salesReturn !== null ? props.salesReturn.return_type : "linked");
const selectedInvoiceId = ref<number | null>(props.salesReturn?.sales_invoice_id ?? null);
const invoiceLines = ref<InvoiceLineRow[]>([]);
const invoiceCustomerId = ref<number | null>(null);
const returnableError = ref<string | null>(null);
const quantities = ref<Record<number, string>>({});

const form = useForm({
    sales_invoice_id: selectedInvoiceId.value,
    customer_id: props.salesReturn?.customer_id ?? 0,
    warehouse_id: props.salesReturn?.warehouse_id ?? 0,
    quarantine_warehouse_id: props.salesReturn?.quarantine_warehouse_id ?? null,
    disposition: props.salesReturn?.disposition ?? "restock",
    reason: props.salesReturn?.reason ?? "",
    lines: [] as {
        sales_invoice_line_id: number | null;
        product_id: number;
        variant_id: number | null;
        unit_id: number | null;
        unit_quantity: string;
    }[],
});

const freeRows = ref<FreeRow[]>([
    { product_id: 0, variant_id: null, unit_id: null, unit_quantity: "" },
]);

const realCustomers = computed(() => props.customers.filter((customer) => !customer.is_walk_in));
const unlinkedAllowed = computed(() => props.salesReturnPolicy === "allow_unlinked");
const hasCableLine = computed(() =>
    invoiceLines.value.some(
        (line) => line.cable_roll_id !== null && parseFloat(quantities.value[line.id] ?? "0") > 0,
    ),
);

function variantsFor(productId: number) {
    return props.productVariants.filter((variant) => variant.product_id === productId);
}

function unitsFor(productId: number) {
    return props.productUnits.filter((unit) => unit.product_id === productId);
}

function maxUnitQuantity(line: InvoiceLineRow): string {
    const base = parseFloat(line.base_quantity);
    const unitQty = parseFloat(line.unit_quantity);
    if (base <= 0 || unitQty <= 0) return "0";
    const maxBase = parseFloat(line.returnable_base_quantity);
    return String((maxBase * unitQty) / base);
}

async function fetchReturnable(invoiceId: number): Promise<void> {
    returnableError.value = null;
    invoiceLines.value = [];
    try {
        const response = await fetch(
            `/businesses/${props.business.id}/sales/invoices/${invoiceId}/returnable`,
            { headers: { Accept: "application/json" } },
        );
        if (!response.ok) throw new Error("fetch failed");
        const data = (await response.json()) as {
            invoice: { customer_id: number; warehouse_id: number | null };
            lines: InvoiceLineRow[];
        };
        invoiceLines.value = data.lines;
        invoiceCustomerId.value = data.invoice.customer_id;
        form.customer_id = data.invoice.customer_id;
        if (data.invoice.warehouse_id !== null) form.warehouse_id = data.invoice.warehouse_id;
        // Prefill the stored quantities on edit.
        if (isEdit && props.salesReturn !== null) {
            for (const stored of props.salesReturn.lines) {
                if (stored.sales_invoice_line_id !== null) {
                    quantities.value[stored.sales_invoice_line_id] = stored.unit_quantity;
                }
            }
        }
    } catch {
        returnableError.value = trans("sales.return_invoice_not_posted");
    }
}

watch(selectedInvoiceId, (value) => {
    form.sales_invoice_id = value;
    quantities.value = {};
    if (value !== null) void fetchReturnable(value);
});

if (selectedInvoiceId.value !== null) void fetchReturnable(selectedInvoiceId.value);

function addFreeRow(): void {
    freeRows.value.push({ product_id: 0, variant_id: null, unit_id: null, unit_quantity: "" });
}

function removeFreeRow(index: number): void {
    freeRows.value.splice(index, 1);
}

function onFreeProductChange(index: number): void {
    const row = freeRows.value[index];
    row.variant_id = null;
    const base = unitsFor(row.product_id).find((unit) => unit.unit_role === "base");
    row.unit_id = base !== undefined ? base.unit_id : null;
}

function fieldError(key: string): string | undefined {
    return (form.errors as Record<string, string | undefined>)[key];
}

function submit(): void {
    if (mode.value === "linked") {
        form.lines = invoiceLines.value
            .filter((line) => parseFloat(quantities.value[line.id] ?? "0") > 0)
            .map((line) => ({
                sales_invoice_line_id: line.id,
                product_id: line.product_id,
                variant_id: line.variant_id,
                unit_id: line.unit_id,
                unit_quantity: quantities.value[line.id],
            }));
        form.sales_invoice_id = selectedInvoiceId.value;
    } else {
        form.lines = freeRows.value
            .filter((row) => row.product_id > 0 && parseFloat(row.unit_quantity) > 0)
            .map((row) => ({
                sales_invoice_line_id: null,
                product_id: row.product_id,
                variant_id: row.variant_id,
                unit_id: row.unit_id,
                unit_quantity: row.unit_quantity,
            }));
        form.sales_invoice_id = null;
    }
    if (hasCableLine.value) form.disposition = "damaged";
    if (isEdit && props.salesReturn !== null) {
        form.put(`/businesses/${props.business.id}/sales/returns/${props.salesReturn.id}`);
    } else {
        form.post(`/businesses/${props.business.id}/sales/returns`);
    }
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-6xl flex-col gap-6">
            <SalesPageHeader
                :title="isEdit ? $t('sales_pages.edit_return') : $t('sales_pages.create_return')"
            />

            <form class="flex flex-col gap-4" @submit.prevent="submit">
                <SalesFormErrors :errors="form.errors" />
                <div class="flex gap-4">
                    <label class="flex items-center gap-1 text-sm">
                        <input v-model="mode" type="radio" value="linked" :disabled="isEdit" />
                        {{ $t("sales.return_linked") }}
                    </label>
                    <label class="flex items-center gap-1 text-sm">
                        <input
                            v-model="mode"
                            type="radio"
                            value="no_invoice"
                            :disabled="isEdit || !unlinkedAllowed"
                        />
                        {{ $t("sales.return_no_invoice") }}
                    </label>
                </div>
                <p v-if="mode === 'no_invoice' && !unlinkedAllowed" class="text-sm text-red-700">
                    {{ $t("sales.return_linked_only") }}
                </p>

                <div v-if="mode === 'linked'" class="flex flex-col gap-1 text-sm">
                    {{ $t("sales.linked_invoice") }}
                    <select
                        v-model="selectedInvoiceId"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        :disabled="isEdit"
                    >
                        <option :value="null">{{ $t("sales.select_invoice") }}</option>
                        <option
                            v-for="invoice in props.postedInvoices"
                            :key="invoice.id"
                            :value="invoice.id"
                        >
                            {{ invoice.document_number }} — {{ money(invoice.total_amount) }}
                        </option>
                    </select>
                    <p v-if="returnableError" class="text-sm text-red-700">{{ returnableError }}</p>
                    <p v-if="form.errors.sales_invoice_id" class="text-sm text-red-700">
                        {{ form.errors.sales_invoice_id }}
                    </p>
                </div>

                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("sales.customer") }}
                    <select
                        v-model="form.customer_id"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        :disabled="mode === 'linked'"
                    >
                        <option
                            v-for="customer in mode === 'linked' ? props.customers : realCustomers"
                            :key="customer.id"
                            :value="customer.id"
                        >
                            {{ customer.name }} ({{ customer.code }})
                        </option>
                    </select>
                </label>

                <div class="flex flex-wrap gap-2">
                    <label class="flex flex-col gap-1 text-sm">
                        {{ $t("sales.warehouse") }}
                        <select
                            v-model="form.warehouse_id"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option
                                v-for="warehouse in props.warehouses"
                                :key="warehouse.id"
                                :value="warehouse.id"
                            >
                                {{ warehouse.name }}
                            </option>
                        </select>
                    </label>
                    <label class="flex flex-col gap-1 text-sm">
                        {{ $t("sales.disposition") }}
                        <select
                            v-model="form.disposition"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option value="restock">{{ $t("sales.disposition_restock") }}</option>
                            <option value="damaged">{{ $t("sales.disposition_damaged") }}</option>
                            <option value="quarantine">
                                {{ $t("sales.disposition_quarantine") }}
                            </option>
                        </select>
                    </label>
                    <label
                        v-if="form.disposition === 'quarantine'"
                        class="flex flex-col gap-1 text-sm"
                    >
                        {{ $t("sales.disposition_quarantine") }}
                        <select
                            v-model="form.quarantine_warehouse_id"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option :value="null">—</option>
                            <option
                                v-for="warehouse in props.quarantineWarehouses"
                                :key="warehouse.id"
                                :value="warehouse.id"
                            >
                                {{ warehouse.name }}
                            </option>
                        </select>
                    </label>
                </div>

                <p class="text-sm text-slate-600">
                    {{ $t(`sales_pages.disposition_${form.disposition}_note`) }}
                </p>
                <p v-if="form.errors.customer_id" class="text-sm text-red-700">
                    {{ form.errors.customer_id }}
                </p>
                <p v-if="form.errors.warehouse_id" class="text-sm text-red-700">
                    {{ form.errors.warehouse_id }}
                </p>
                <p v-if="form.errors.disposition" class="text-sm text-red-700">
                    {{ form.errors.disposition }}
                </p>

                <div
                    v-if="mode === 'linked' && invoiceLines.length > 0"
                    class="flex flex-col gap-2"
                >
                    <h2 class="text-base font-semibold">{{ $t("sales.return_lines") }}</h2>
                    <div
                        v-for="line in invoiceLines"
                        :key="line.id"
                        class="flex flex-wrap items-center gap-2 rounded-xl border border-slate-200 bg-white px-4 py-4 text-sm"
                    >
                        <span class="font-medium">
                            {{ line.product?.name_ar ?? "" }}
                            <span v-if="line.variant !== null">— {{ line.variant.name }}</span>
                        </span>
                        <span class="text-slate-600">
                            {{ $t("sales.returnable_quantity") }}:
                            {{ quantity(maxUnitQuantity(line)) }}
                            {{ line.unit?.name_ar ?? "" }}
                        </span>
                        <span v-if="line.cable_roll_id !== null" class="text-amber-700">
                            {{ $t("sales.return_cable_damaged_only") }}
                        </span>
                        <label class="flex flex-col gap-1 text-sm">
                            {{ $t("sales_pages.quantity_returned") }}
                            <input
                                v-model="quantities[line.id]"
                                type="text"
                                inputmode="decimal"
                                class="w-20 rounded-lg border border-slate-300 px-3 py-2 text-sm"
                            />
                        </label>
                    </div>
                </div>

                <div v-if="mode === 'no_invoice'" class="flex flex-col gap-2">
                    <h2 class="text-base font-semibold">{{ $t("sales.return_lines") }}</h2>
                    <div
                        v-for="(row, index) in freeRows"
                        :key="index"
                        class="flex flex-wrap items-center gap-2 rounded-xl border border-slate-200 bg-white px-4 py-4"
                    >
                        <label class="flex min-w-48 flex-1 flex-col gap-1 text-sm">
                            {{ $t("sales.product") }}
                            <select
                                v-model="row.product_id"
                                class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                @change="onFreeProductChange(index)"
                            >
                                <option :value="0">{{ $t("sales_pages.select_product") }}</option>
                                <option
                                    v-for="product in props.products"
                                    :key="product.id"
                                    :value="product.id"
                                >
                                    {{ product.name_ar }} ({{ product.sku }})
                                </option>
                            </select>
                            <span
                                v-if="fieldError(`lines.${index}.product_id`)"
                                class="text-sm text-red-700"
                            >
                                {{ fieldError(`lines.${index}.product_id`) }}
                            </span>
                        </label>
                        <label class="flex flex-col gap-1 text-sm">
                            {{ $t("sales.variant") }}
                            <select
                                v-model="row.variant_id"
                                class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                            >
                                <option :value="null">{{ $t("sales_pages.no_variant") }}</option>
                                <option
                                    v-for="variant in variantsFor(row.product_id)"
                                    :key="variant.id"
                                    :value="variant.id"
                                >
                                    {{ variant.name }}
                                </option>
                            </select>
                        </label>
                        <label class="flex flex-col gap-1 text-sm">
                            {{ $t("sales.unit") }}
                            <select
                                v-model="row.unit_id"
                                class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                            >
                                <option :value="null">{{ $t("sales_pages.select_unit") }}</option>
                                <option
                                    v-for="unit in unitsFor(row.product_id)"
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
                            {{ $t("sales_pages.quantity_returned") }}
                            <input
                                v-model="row.unit_quantity"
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
                        <button
                            type="button"
                            :aria-label="$t('sales_pages.remove_line')"
                            :title="$t('sales_pages.remove_line')"
                            @click="removeFreeRow(index)"
                        >
                            ✕
                        </button>
                    </div>
                    <button
                        type="button"
                        class="self-start rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                        @click="addFreeRow"
                    >
                        + {{ $t("app.actions.add_line") }}
                    </button>
                </div>

                <label class="flex flex-col gap-1 text-sm">
                    {{ $t("sales.return_reason") }}
                    <textarea
                        v-model="form.reason"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        rows="2"
                    />
                    <span v-if="form.errors.reason" class="text-sm text-red-700">
                        {{ form.errors.reason }}
                    </span>
                </label>

                <button
                    type="submit"
                    :disabled="form.processing"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                >
                    {{ $t("sales_pages.save_return") }}
                </button>
            </form>
        </div>
    </AppLayout>
</template>
