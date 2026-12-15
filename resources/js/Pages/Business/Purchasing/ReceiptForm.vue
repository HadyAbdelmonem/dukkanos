<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";
import SalesFormErrors from "../../../Components/Sales/SalesFormErrors.vue";
import { quantity as qtyText } from "../../../Components/Sales/salesFormat";
import DateField from "../../../Components/DateField.vue";

// Purchase receipt form (F7.3 + Batch C): created from an order
// (lines pre-filled with the remaining quantities) or edited
// while draft. The product is locked to the order lines — no
// free product change on a receipt from an order; only the unit
// and received quantity are editable, with ordered / remaining
// shown beside the entered quantity. The header shows the
// order's supplier and warehouse and carries the receipt date +
// supplier delivery-note number (nullable header data; cost is
// never entered here — the server takes it from the order line).
type LineInput = {
    product_id: number;
    variant_id: number | null;
    unit_id: number | null;
    unit_quantity: string;
    product_name: string;
    sku: string;
    variant_name: string | null;
    ordered_quantity: string | null;
    remaining_quantity: string | null;
};
type StoredLine = {
    product_id: number;
    variant_id: number | null;
    unit_id: number | null;
    unit_quantity: string;
    product: { id: number; name_ar: string; sku: string } | null;
    variant: { id: number; name: string } | null;
};
type OrderLine = {
    product_id: number;
    variant_id: number | null;
    unit_id: number | null;
    unit_quantity: string;
    conversion_factor_snapshot: string;
    base_quantity: string;
    product: { id: number; name_ar: string; sku: string } | null;
    variant: { id: number; name: string } | null;
    unit: { id: number; name_ar: string } | null;
};

const props = defineProps<{
    business: { id: number; name: string };
    receipt: {
        id: number;
        document_number: string;
        notes: string | null;
        receipt_date: string | null;
        supplier_delivery_note_number: string | null;
        warehouse: { id: number; name: string } | null;
        lines: StoredLine[];
    } | null;
    order: {
        id: number;
        document_number: string;
        supplier: { id: number; name: string } | null;
        warehouse: { id: number; name: string } | null;
        lines: OrderLine[];
    } | null;
    remaining: Record<string, string>;
    productUnits: {
        product_id: number;
        unit_id: number;
        unit_name: string;
        unit_role: string;
        conversion_factor: string;
    }[];
}>();

function remainingFor(line: OrderLine): string {
    const key = `${line.product_id}:${line.variant_id ?? 0}`;
    const left = Number(props.remaining[key] ?? 0);
    const factor = Number(line.conversion_factor_snapshot || 1);
    return String(Math.floor((left / factor) * 1000) / 1000);
}

function orderLineFor(productId: number, variantId: number | null): OrderLine | undefined {
    return props.order?.lines.find(
        (line) => line.product_id === productId && (line.variant_id ?? null) === variantId,
    );
}

const form = useForm({
    receipt_date: props.receipt?.receipt_date ?? "",
    supplier_delivery_note_number: props.receipt?.supplier_delivery_note_number ?? "",
    notes: props.receipt?.notes ?? "",
    lines: (props.receipt !== null
        ? props.receipt.lines.map((line) => {
              const orderLine = orderLineFor(line.product_id, line.variant_id);
              return {
                  product_id: line.product_id,
                  variant_id: line.variant_id,
                  unit_id: line.unit_id,
                  unit_quantity: line.unit_quantity,
                  product_name: line.product?.name_ar ?? orderLine?.product?.name_ar ?? "",
                  sku: line.product?.sku ?? orderLine?.product?.sku ?? "",
                  variant_name: line.variant?.name ?? orderLine?.variant?.name ?? null,
                  ordered_quantity: orderLine?.unit_quantity ?? null,
                  remaining_quantity: orderLine !== undefined ? remainingFor(orderLine) : null,
              };
          })
        : (props.order?.lines ?? []).map((line) => ({
              product_id: line.product_id,
              variant_id: line.variant_id,
              unit_id: line.unit_id,
              unit_quantity: remainingFor(line),
              product_name: line.product?.name_ar ?? "",
              sku: line.product?.sku ?? "",
              variant_name: line.variant?.name ?? null,
              ordered_quantity: line.unit_quantity,
              remaining_quantity: remainingFor(line),
          }))) as LineInput[],
});

form.transform((data) => ({
    receipt_date: data.receipt_date === "" ? null : data.receipt_date,
    supplier_delivery_note_number:
        data.supplier_delivery_note_number.trim() === ""
            ? null
            : data.supplier_delivery_note_number.trim(),
    notes: data.notes === "" ? null : data.notes,
    lines: data.lines.map((line) => ({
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

const inputClass =
    "w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-cyan-600 focus:outline-none focus:ring-1 focus:ring-cyan-600";
const labelClass = "flex flex-col gap-1 text-sm font-medium text-slate-700";

function submit(): void {
    if (props.receipt !== null) {
        form.put(`/businesses/${props.business.id}/purchasing/receipts/${props.receipt.id}`);
    } else if (props.order !== null) {
        form.post(`/businesses/${props.business.id}/purchasing/orders/${props.order.id}/receipts`);
    }
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-4xl flex-col gap-4">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">
                    {{
                        props.receipt !== null
                            ? $t("purchasing.edit_receipt")
                            : $t("purchasing.create_receipt")
                    }}
                </h1>
                <p v-if="props.order !== null" class="mt-1 text-sm text-slate-500">
                    {{ $t("purchasing.order") }}: {{ props.order.document_number }}
                </p>
            </div>

            <SalesFormErrors :errors="form.errors" />
            <p v-if="fieldError('lines')" class="text-sm font-medium text-red-700">
                {{ fieldError("lines") }}
            </p>

            <form class="flex flex-col gap-4" @submit.prevent="submit">
                <section class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                    <h2 class="mb-3 text-base font-bold">{{ $t("purchasing.receipt_data") }}</h2>
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div :class="labelClass">
                            {{ $t("purchasing.supplier") }}
                            <p
                                class="rounded-lg bg-slate-50 px-3 py-2 text-sm font-medium text-slate-900"
                            >
                                {{ props.order?.supplier?.name ?? "—" }}
                            </p>
                        </div>
                        <div :class="labelClass">
                            {{ $t("purchasing.warehouse") }}
                            <p
                                class="rounded-lg bg-slate-50 px-3 py-2 text-sm font-medium text-slate-900"
                            >
                                {{
                                    props.order?.warehouse?.name ??
                                    props.receipt?.warehouse?.name ??
                                    "—"
                                }}
                            </p>
                        </div>
                        <label :class="labelClass">
                            {{ $t("purchasing.receipt_date") }}
                            <DateField v-model="form.receipt_date" />
                            <span v-if="fieldError('receipt_date')" class="text-xs text-red-700">
                                {{ $date(fieldError("receipt_date")) }}
                            </span>
                        </label>
                        <label :class="labelClass">
                            {{ $t("purchasing.supplier_delivery_note_number") }}
                            <input
                                v-model="form.supplier_delivery_note_number"
                                type="text"
                                maxlength="64"
                                :class="inputClass"
                            />
                            <span
                                v-if="fieldError('supplier_delivery_note_number')"
                                class="text-xs text-red-700"
                            >
                                {{ fieldError("supplier_delivery_note_number") }}
                            </span>
                        </label>
                    </div>
                </section>

                <section class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                    <h2 class="mb-1 text-base font-bold">{{ $t("purchasing.lines") }}</h2>
                    <p class="mb-3 text-sm text-slate-500">
                        {{ $t("purchasing.product_locked_to_order") }}
                    </p>
                    <div class="flex flex-col gap-3">
                        <div
                            v-for="(line, index) in form.lines"
                            :key="index"
                            class="grid grid-cols-1 gap-3 rounded-lg border border-slate-200 p-3 sm:grid-cols-2 lg:grid-cols-[2fr_1fr_1fr] lg:items-start"
                        >
                            <div :class="labelClass">
                                {{ $t("purchasing.product") }}
                                <p
                                    class="rounded-lg bg-slate-50 px-3 py-2 text-sm font-medium text-slate-900"
                                >
                                    {{ line.product_name }}
                                    <span v-if="line.variant_name">— {{ line.variant_name }}</span>
                                    <span v-if="line.sku" class="text-xs text-slate-500">
                                        ({{ line.sku }})
                                    </span>
                                </p>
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
                                <span class="text-xs font-normal text-slate-500">
                                    {{ $t("purchasing.ordered_quantity") }}:
                                    {{ qtyText(line.ordered_quantity) }} ·
                                    {{ $t("purchasing.remaining_quantity") }}:
                                    {{ qtyText(line.remaining_quantity) }}
                                </span>
                                <span
                                    v-if="lineError(index, 'unit_quantity')"
                                    class="text-xs text-red-700"
                                >
                                    {{ lineError(index, "unit_quantity") }}
                                </span>
                            </label>
                        </div>
                    </div>
                </section>

                <section class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                    <label :class="labelClass">
                        {{ $t("purchasing.notes") }}
                        <textarea v-model="form.notes" rows="2" :class="inputClass" />
                        <span v-if="fieldError('notes')" class="text-xs text-red-700">
                            {{ fieldError("notes") }}
                        </span>
                    </label>
                </section>

                <div class="flex gap-2">
                    <button
                        type="submit"
                        class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                        :disabled="form.processing"
                    >
                        {{ $t("app.save") }}
                    </button>
                </div>
            </form>
        </div>
    </AppLayout>
</template>
