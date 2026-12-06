<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";

// Supplier RMA form (F7.7): one form
// for create and edit. The lines name a
// POSTED invoice line and a quantity;
// the cost and the cap come from the
// invoice line on the server.
const props = defineProps<{
    business: { id: number; name: string };
    rma?: {
        id: number;
        document_number: string;
        status: string;
        reason: string | null;
        customer_return_reference: string | null;
        warranty_until: string | null;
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
        lines: {
            id: number;
            product_id: number;
            product_name: string;
            unit_id: number | null;
            unit_quantity: string;
            cost_snapshot: string;
            base_quantity: string;
        }[];
    } | null;
    suppliers: { id: number; name: string }[];
    warehouses: { id: number; name: string; warehouse_type: string }[];
}>();

const form = useForm({
    supplier_id: props.invoice?.supplier_id ?? props.suppliers[0]?.id ?? 0,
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

function submit(): void {
    if (props.rma !== undefined) {
        form.transform((data) => ({
            ...data,
            reason: data.reason.trim() === "" ? null : data.reason.trim(),
            customer_return_reference:
                data.customer_return_reference.trim() === ""
                    ? null
                    : data.customer_return_reference.trim(),
            warranty_until: data.warranty_until.trim() === "" ? null : data.warranty_until.trim(),
        })).put(`/businesses/${props.business.id}/purchasing/rmas/${props.rma.id}`);
        return;
    }
    form.transform((data) => ({
        ...data,
        reason: data.reason.trim() === "" ? null : data.reason.trim(),
        customer_return_reference:
            data.customer_return_reference.trim() === ""
                ? null
                : data.customer_return_reference.trim(),
        warranty_until: data.warranty_until.trim() === "" ? null : data.warranty_until.trim(),
    })).post(
        `/businesses/${props.business.id}/purchasing/rmas?purchase_invoice_id=${props.invoice?.id ?? ""}`,
    );
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-3xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">
                    {{
                        props.rma === undefined
                            ? $t("purchasing.create_rma")
                            : props.rma.document_number
                    }}
                </h1>
                <p v-if="props.invoice !== null" class="mt-1 text-sm text-slate-500">
                    {{ $t("purchasing.document_number") }}:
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
                            {{ $t("purchasing.reason") }}
                        </label>
                        <input
                            v-model="form.reason"
                            type="text"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-slate-700">
                            {{ $t("purchasing.customer_return_reference") }}
                        </label>
                        <input
                            v-model="form.customer_return_reference"
                            type="text"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-slate-700">
                            {{ $t("purchasing.warranty_until") }}
                        </label>
                        <input
                            v-model="form.warranty_until"
                            type="date"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </div>
                </div>

                <div class="flex flex-col gap-3">
                    <div
                        v-for="(line, index) in form.lines"
                        :key="index"
                        class="grid grid-cols-1 gap-3 rounded-lg border border-slate-200 p-3 sm:grid-cols-2 lg:grid-cols-[2fr_1fr_2fr_1fr_auto] lg:items-end"
                    >
                        <div>
                            <label class="block text-sm font-medium text-slate-700">
                                {{ $t("purchasing.product") }}
                            </label>
                            <select
                                v-model="line.purchase_invoice_line_id"
                                class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                            >
                                <option
                                    v-for="invoiceLine in props.invoice?.lines ?? []"
                                    :key="invoiceLine.id"
                                    :value="invoiceLine.id"
                                >
                                    {{ invoiceLine.product_name }} ({{ invoiceLine.base_quantity }})
                                </option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700">
                                {{ $t("purchasing.quantity") }}
                            </label>
                            <input
                                v-model="line.unit_quantity"
                                type="text"
                                inputmode="decimal"
                                class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                            />
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700">
                                {{ $t("purchasing.defect_description") }}
                            </label>
                            <input
                                v-model="line.defect_description"
                                type="text"
                                class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                            />
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700">
                                {{ $t("purchasing.serial_number") }}
                            </label>
                            <input
                                v-model="line.serial_number"
                                type="text"
                                class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                            />
                        </div>
                        <button
                            type="button"
                            class="rounded-lg border border-red-300 px-3 py-2 text-sm font-medium text-red-700 hover:bg-red-50"
                            @click="removeLine(index)"
                        >
                            ✕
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

                <div v-if="form.errors.lines" class="text-sm text-red-600">
                    {{ form.errors.lines }}
                </div>

                <button
                    type="submit"
                    :disabled="form.processing"
                    class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                >
                    {{ $t("app.save") }}
                </button>
            </form>
        </div>
    </AppLayout>
</template>
