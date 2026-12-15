<script setup lang="ts">
import { computed, ref } from "vue";
import { router, useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";
import SalesFormErrors from "../../../Components/Sales/SalesFormErrors.vue";
import { money, quantity as qtyText } from "../../../Components/Sales/salesFormat";
import DateField from "../../../Components/DateField.vue";

// Supplier RMA form (F7.7 + Batch C): one form for create and
// edit. The lines name a POSTED invoice line and a quantity;
// the cost and the cap come from the invoice line on the
// server. Creating directly from the list (no invoice in the
// URL) first shows an invoice picker — supplier filter +
// document-number search over posted invoices — and picking an
// invoice reloads the form with its lines. The supplier is
// locked to the invoice's supplier.
const props = defineProps<{
    business: { id: number; name: string };
    rma?: {
        id: number;
        document_number: string;
        status: string;
        reason: string | null;
        customer_return_reference: string | null;
        warranty_until: string | null;
        supplier_id: number;
        warehouse_id: number;
        lines: {
            purchase_invoice_line_id: number;
            unit_id: number | null;
            unit_quantity: string;
            defect_description: string | null;
            serial_number: string | null;
        }[];
    };
    invoice: {
        id: number;
        document_number: string;
        supplier_id: number;
        supplier_name: string;
        lines: {
            id: number;
            product_id: number;
            product_name: string;
            sku: string;
            unit_id: number | null;
            unit_name: string | null;
            unit_quantity: string;
            cost_snapshot: string;
            base_quantity: string;
        }[];
    } | null;
    pickerInvoices: {
        id: number;
        document_number: string;
        supplier_id: number;
        supplier_name: string;
        total_amount: string;
        posted_at: string | null;
    }[];
    pickerFilters: { supplier_id: string | null; search: string | null };
    suppliers: { id: number; name: string }[];
    warehouses: { id: number; name: string; warehouse_type: string }[];
}>();

const needsPicker = computed(() => props.rma === undefined && props.invoice === null);
const pickerSupplierId = ref<string>(props.pickerFilters.supplier_id ?? "");
const pickerSearch = ref<string>(props.pickerFilters.search ?? "");

function applyPickerFilters(): void {
    const params: Record<string, string> = {};
    if (pickerSupplierId.value !== "") {
        params.picker_supplier_id = pickerSupplierId.value;
    }
    if (pickerSearch.value.trim() !== "") {
        params.picker_search = pickerSearch.value.trim();
    }
    router.get(`/businesses/${props.business.id}/purchasing/rmas/create`, params);
}

function pickInvoice(invoiceId: number): void {
    router.get(`/businesses/${props.business.id}/purchasing/rmas/create`, {
        purchase_invoice_id: String(invoiceId),
    });
}

const form = useForm({
    supplier_id: props.invoice?.supplier_id ?? props.rma?.supplier_id ?? 0,
    warehouse_id: props.rma?.warehouse_id ?? props.warehouses[0]?.id ?? 0,
    reason: props.rma?.reason ?? "",
    customer_return_reference: props.rma?.customer_return_reference ?? "",
    warranty_until: props.rma?.warranty_until ?? "",
    lines: props.rma?.lines.map((line) => ({
        purchase_invoice_line_id: line.purchase_invoice_line_id,
        unit_id: line.unit_id,
        unit_quantity: line.unit_quantity,
        defect_description: line.defect_description ?? "",
        serial_number: line.serial_number ?? "",
    })) ?? [
        {
            purchase_invoice_line_id: props.invoice?.lines[0]?.id ?? 0,
            unit_id: null as number | null,
            unit_quantity: "",
            defect_description: "",
            serial_number: "",
        },
    ],
});

function fieldError(key: string): string | undefined {
    return (form.errors as Record<string, string | undefined>)[key];
}
function lineError(index: number, field: string): string | undefined {
    return fieldError(`lines.${index}.${field}`);
}

function addLine(): void {
    form.lines.push({
        purchase_invoice_line_id: props.invoice?.lines[0]?.id ?? 0,
        unit_id: null,
        unit_quantity: "",
        defect_description: "",
        serial_number: "",
    });
}

function removeLine(index: number): void {
    form.lines.splice(index, 1);
}

const inputClass =
    "w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-cyan-600 focus:outline-none focus:ring-1 focus:ring-cyan-600 disabled:bg-slate-50 disabled:text-slate-500";
const labelClass = "flex flex-col gap-1 text-sm font-medium text-slate-700";

function submit(): void {
    const transform = (data: ReturnType<typeof form.data>) => ({
        ...data,
        reason: data.reason.trim() === "" ? null : data.reason.trim(),
        customer_return_reference:
            data.customer_return_reference.trim() === ""
                ? null
                : data.customer_return_reference.trim(),
        warranty_until: data.warranty_until.trim() === "" ? null : data.warranty_until.trim(),
    });
    if (props.rma !== undefined) {
        form.transform(transform).put(
            `/businesses/${props.business.id}/purchasing/rmas/${props.rma.id}`,
        );
        return;
    }
    form.transform(transform).post(
        `/businesses/${props.business.id}/purchasing/rmas?purchase_invoice_id=${props.invoice?.id ?? ""}`,
    );
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-3xl flex-col gap-4">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">
                    {{
                        props.rma === undefined
                            ? $t("purchasing.create_rma")
                            : props.rma.document_number
                    }}
                </h1>
                <p v-if="props.invoice !== null" class="mt-1 text-sm text-slate-500">
                    {{ $t("purchasing.invoice") }}: {{ props.invoice.document_number }} ·
                    {{ props.invoice.supplier_name }}
                </p>
            </div>

            <!-- Invoice picker: direct create from the list -->
            <section
                v-if="needsPicker"
                class="rounded-xl border border-slate-200 bg-white px-4 py-4"
            >
                <h2 class="mb-1 text-base font-bold">
                    {{ $t("purchasing.select_invoice_first") }}
                </h2>
                <p class="mb-3 text-sm text-slate-500">
                    {{ $t("purchasing.select_invoice_hint") }}
                </p>
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-[1fr_1fr_auto] sm:items-end">
                    <label :class="labelClass">
                        {{ $t("purchasing.supplier") }}
                        <select v-model="pickerSupplierId" :class="inputClass">
                            <option value="">{{ $t("purchasing.all_suppliers") }}</option>
                            <option
                                v-for="supplier in props.suppliers"
                                :key="supplier.id"
                                :value="String(supplier.id)"
                            >
                                {{ supplier.name }}
                            </option>
                        </select>
                    </label>
                    <label :class="labelClass">
                        {{ $t("purchasing.invoice") }}
                        <input
                            v-model="pickerSearch"
                            type="text"
                            :placeholder="$t('purchasing.invoice_search_placeholder')"
                            :class="inputClass"
                            @keydown.enter.prevent="applyPickerFilters"
                        />
                    </label>
                    <button
                        type="button"
                        class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                        @click="applyPickerFilters"
                    >
                        {{ $t("app.actions.search") }}
                    </button>
                </div>
                <ul v-if="props.pickerInvoices.length > 0" class="mt-4 flex flex-col gap-2">
                    <li v-for="invoice in props.pickerInvoices" :key="invoice.id">
                        <button
                            type="button"
                            class="flex w-full flex-wrap items-center justify-between gap-2 rounded-lg border border-slate-200 px-3 py-2 text-start text-sm hover:bg-slate-50"
                            @click="pickInvoice(invoice.id)"
                        >
                            <span class="font-medium text-slate-900">
                                {{ invoice.document_number }}
                                <span class="font-normal text-slate-500">
                                    · {{ invoice.supplier_name }}
                                </span>
                            </span>
                            <span class="text-slate-500">
                                {{ $datetime(invoice.posted_at ?? "") }} ·
                                {{ money(invoice.total_amount) }}
                            </span>
                        </button>
                    </li>
                </ul>
                <p v-else class="mt-4 text-sm text-slate-500">
                    {{ $t("purchasing.no_posted_invoices") }}
                </p>
            </section>

            <template v-else>
                <SalesFormErrors :errors="form.errors" />
                <p v-if="fieldError('lines')" class="text-sm font-medium text-red-700">
                    {{ fieldError("lines") }}
                </p>

                <form
                    class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-4"
                    @submit.prevent="submit"
                >
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <label :class="labelClass">
                            {{ $t("purchasing.supplier") }}
                            <select v-model="form.supplier_id" disabled :class="inputClass">
                                <option
                                    v-for="supplier in props.suppliers"
                                    :key="supplier.id"
                                    :value="supplier.id"
                                >
                                    {{ supplier.name }}
                                </option>
                            </select>
                            <span class="text-xs font-normal text-slate-500">
                                {{ $t("purchasing.supplier_locked_to_invoice") }}
                            </span>
                            <span v-if="fieldError('supplier_id')" class="text-xs text-red-700">
                                {{ fieldError("supplier_id") }}
                            </span>
                        </label>
                        <label :class="labelClass">
                            {{ $t("purchasing.warehouse") }}
                            <select v-model="form.warehouse_id" :class="inputClass">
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
                            {{ $t("purchasing.reason") }}
                            <input v-model="form.reason" type="text" :class="inputClass" />
                            <span v-if="fieldError('reason')" class="text-xs text-red-700">
                                {{ fieldError("reason") }}
                            </span>
                        </label>
                        <label :class="labelClass">
                            {{ $t("purchasing.customer_return_reference") }}
                            <input
                                v-model="form.customer_return_reference"
                                type="text"
                                :class="inputClass"
                            />
                            <span
                                v-if="fieldError('customer_return_reference')"
                                class="text-xs text-red-700"
                            >
                                {{ fieldError("customer_return_reference") }}
                            </span>
                        </label>
                        <label :class="labelClass">
                            {{ $t("purchasing.warranty_until") }}
                            <DateField v-model="form.warranty_until" />
                            <span v-if="fieldError('warranty_until')" class="text-xs text-red-700">
                                {{ fieldError("warranty_until") }}
                            </span>
                        </label>
                    </div>

                    <div class="flex flex-col gap-3">
                        <div
                            v-for="(line, index) in form.lines"
                            :key="index"
                            class="grid grid-cols-1 gap-3 rounded-lg border border-slate-200 p-3 sm:grid-cols-2 lg:grid-cols-[2fr_1fr_2fr_1fr_auto] lg:items-start"
                        >
                            <label :class="labelClass">
                                {{ $t("purchasing.product") }}
                                <select v-model="line.purchase_invoice_line_id" :class="inputClass">
                                    <option
                                        v-for="invoiceLine in props.invoice?.lines ?? []"
                                        :key="invoiceLine.id"
                                        :value="invoiceLine.id"
                                    >
                                        {{ invoiceLine.product_name }} ({{ invoiceLine.sku }}) ·
                                        {{ $t("purchasing.invoiced_quantity") }}:
                                        {{ qtyText(invoiceLine.unit_quantity) }}
                                        {{ invoiceLine.unit_name ?? "" }}
                                    </option>
                                </select>
                                <span
                                    v-if="lineError(index, 'purchase_invoice_line_id')"
                                    class="text-xs text-red-700"
                                >
                                    {{ lineError(index, "purchase_invoice_line_id") }}
                                </span>
                            </label>
                            <label :class="labelClass">
                                {{ $t("purchasing.quantity") }}
                                <input
                                    v-model="line.unit_quantity"
                                    type="text"
                                    inputmode="decimal"
                                    :class="inputClass"
                                />
                                <span
                                    v-if="lineError(index, 'unit_quantity')"
                                    class="text-xs text-red-700"
                                >
                                    {{ lineError(index, "unit_quantity") }}
                                </span>
                            </label>
                            <label :class="labelClass">
                                {{ $t("purchasing.defect_description") }}
                                <input
                                    v-model="line.defect_description"
                                    type="text"
                                    :class="inputClass"
                                />
                                <span
                                    v-if="lineError(index, 'defect_description')"
                                    class="text-xs text-red-700"
                                >
                                    {{ lineError(index, "defect_description") }}
                                </span>
                            </label>
                            <label :class="labelClass">
                                {{ $t("purchasing.serial_number") }}
                                <input
                                    v-model="line.serial_number"
                                    type="text"
                                    :class="inputClass"
                                />
                                <span
                                    v-if="lineError(index, 'serial_number')"
                                    class="text-xs text-red-700"
                                >
                                    {{ lineError(index, "serial_number") }}
                                </span>
                            </label>
                            <button
                                type="button"
                                class="rounded-lg border border-red-300 px-3 py-2 text-sm font-medium text-red-700 hover:bg-red-50 lg:mt-6"
                                @click="removeLine(index)"
                            >
                                {{ $t("app.actions.remove") }}
                            </button>
                        </div>
                        <button
                            type="button"
                            class="self-start rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                            @click="addLine"
                        >
                            + {{ $t("purchasing.lines") }}
                        </button>
                    </div>

                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                    >
                        {{ $t("app.save") }}
                    </button>
                </form>
            </template>
        </div>
    </AppLayout>
</template>
