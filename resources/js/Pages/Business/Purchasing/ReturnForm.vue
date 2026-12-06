<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";

// Purchase return form (F7.5): created
// from a posted invoice (the lines are
// pre-filled with the returnable
// quantities) or without an invoice, or
// edited while draft. The cost and the tax
// are never entered here — the server
// takes them from the invoice line (or the
// average cost for a no-invoice return).
type LineInput = {
    purchase_invoice_line_id: number | null;
    product_id: number;
    variant_id: number | null;
    unit_id: number | null;
    unit_quantity: string;
};

type StoredLine = {
    purchase_invoice_line_id: number | null;
    product_id: number;
    variant_id: number | null;
    unit_id: number | null;
    unit_quantity: string;
};

type InvoiceLine = {
    id: number;
    product_id: number;
    variant_id: number | null;
    unit_id: number | null;
    unit_quantity: string;
    conversion_factor_snapshot: string;
    base_quantity: string;
    product: { id: number; name_ar: string; sku: string } | null;
    unit: { id: number; name_ar: string } | null;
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
        lines: StoredLine[];
    } | null;
    invoice: {
        id: number;
        document_number: string;
        supplier_id: number;
        lines: InvoiceLine[];
    } | null;
    returnable: Record<string, string>;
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

function returnableFor(line: InvoiceLine): string {
    const key = `${line.product_id}:${line.variant_id ?? 0}`;
    const left = Number(props.returnable[key] ?? 0);
    const factor = Number(line.conversion_factor_snapshot || 1);
    return String(Math.floor((left / factor) * 1000) / 1000);
}

const form = useForm({
    supplier_id: props.purchaseReturn?.supplier_id ?? props.invoice?.supplier_id ?? 0,
    warehouse_id: props.purchaseReturn?.warehouse_id ?? 0,
    quarantine_warehouse_id: props.purchaseReturn?.quarantine_warehouse_id ?? null,
    disposition: props.purchaseReturn?.disposition ?? "restock",
    reason: props.purchaseReturn?.reason ?? "",
    lines: (props.purchaseReturn !== null
        ? props.purchaseReturn.lines.map((line) => ({
              purchase_invoice_line_id: line.purchase_invoice_line_id,
              product_id: line.product_id,
              variant_id: line.variant_id,
              unit_id: line.unit_id,
              unit_quantity: line.unit_quantity,
          }))
        : (props.invoice?.lines ?? []).map((line) => ({
              purchase_invoice_line_id: line.id,
              product_id: line.product_id,
              variant_id: line.variant_id,
              unit_id: line.unit_id,
              unit_quantity: returnableFor(line),
          }))) as LineInput[],
});

function unitsFor(productId: number) {
    return props.productUnits.filter((unit) => unit.product_id === productId);
}

function addLine(): void {
    form.lines.push({
        purchase_invoice_line_id: null,
        product_id: 0,
        variant_id: null,
        unit_id: null,
        unit_quantity: "1",
    });
}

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
        <div class="mx-auto flex w-full max-w-4xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">
                    {{
                        props.purchaseReturn !== null
                            ? $t("purchasing.edit_return")
                            : $t("purchasing.create_return")
                    }}
                </h1>
                <p v-if="props.invoice !== null" class="mt-1 text-sm text-slate-500">
                    {{ props.invoice.document_number }}
                </p>
            </div>

            <form
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-4"
                @submit.prevent="submit"
            >
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label class="block text-sm font-medium text-slate-700">
                            {{ $t("purchasing.supplier") }}
                        </label>
                        <select
                            v-model="form.supplier_id"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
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
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-slate-700">
                            {{ $t("purchasing.warehouse") }}
                        </label>
                        <select
                            v-model="form.warehouse_id"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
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
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-slate-700">
                            {{ $t("purchasing.disposition") }}
                        </label>
                        <select
                            v-model="form.disposition"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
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
                    </div>

                    <div v-if="form.disposition === 'quarantine'">
                        <label class="block text-sm font-medium text-slate-700">
                            {{ $t("purchasing.quarantine_warehouse") }}
                        </label>
                        <select
                            v-model="form.quarantine_warehouse_id"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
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
                    </div>

                    <div class="sm:col-span-2">
                        <label class="block text-sm font-medium text-slate-700">
                            {{ $t("purchasing.reason") }}
                        </label>
                        <textarea
                            v-model="form.reason"
                            rows="2"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </div>
                </div>

                <div class="flex flex-col gap-3">
                    <div
                        v-for="(line, index) in form.lines"
                        :key="index"
                        class="grid grid-cols-1 gap-3 rounded-lg border border-slate-200 p-3 sm:grid-cols-2 lg:grid-cols-[2fr_1fr_1fr_auto] lg:items-end"
                    >
                        <div>
                            <label class="block text-sm font-medium text-slate-700">
                                {{ $t("purchasing.product") }}
                            </label>
                            <select
                                v-model="line.product_id"
                                class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                            >
                                <option :value="0">{{ $t("purchasing.product") }}</option>
                                <option
                                    v-for="product in props.products"
                                    :key="product.id"
                                    :value="product.id"
                                >
                                    {{ product.name_ar }}
                                </option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700">
                                {{ $t("purchasing.unit") }}
                            </label>
                            <select
                                v-model="line.unit_id"
                                class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                            >
                                <option :value="null">{{ $t("purchasing.unit") }}</option>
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
                            <label class="block text-sm font-medium text-slate-700">
                                {{ $t("purchasing.quantity") }}
                            </label>
                            <input
                                v-model="line.unit_quantity"
                                type="number"
                                step="0.001"
                                min="0"
                                class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                            />
                        </div>
                        <button
                            type="button"
                            class="rounded-lg border border-red-300 px-3 py-2 text-sm font-medium text-red-700 hover:bg-red-50"
                            @click="form.lines.splice(index, 1)"
                        >
                            {{ $t("app.actions.remove") }}
                        </button>
                    </div>
                </div>

                <button
                    v-if="props.invoice === null"
                    type="button"
                    class="self-start rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    @click="addLine"
                >
                    {{ $t("purchasing.add_line") }}
                </button>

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
