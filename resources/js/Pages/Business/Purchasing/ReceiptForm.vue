<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";

// Purchase receipt form (F7.3): created
// from an order (the lines are pre-filled
// with the order's remaining quantities)
// or edited while draft. The cost is never
// entered here — the server takes it from
// the order line.
type LineInput = {
    product_id: number;
    variant_id: number | null;
    unit_id: number | null;
    unit_quantity: string;
};

type StoredLine = {
    product_id: number;
    variant_id: number | null;
    unit_id: number | null;
    unit_quantity: string;
};

type OrderLine = {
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
    receipt: {
        id: number;
        notes: string | null;
        lines: StoredLine[];
    } | null;
    order: {
        id: number;
        document_number: string;
        lines: OrderLine[];
    } | null;
    remaining: Record<string, string>;
    products: { id: number; name_ar: string; sku: string }[];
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

const form = useForm({
    notes: props.receipt?.notes ?? "",
    lines: (props.receipt !== null
        ? props.receipt.lines.map((line) => ({
              product_id: line.product_id,
              variant_id: line.variant_id,
              unit_id: line.unit_id,
              unit_quantity: line.unit_quantity,
          }))
        : (props.order?.lines ?? []).map((line) => ({
              product_id: line.product_id,
              variant_id: line.variant_id,
              unit_id: line.unit_id,
              unit_quantity: remainingFor(line),
          }))) as LineInput[],
});

function unitsFor(productId: number) {
    return props.productUnits.filter((unit) => unit.product_id === productId);
}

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
        <div class="mx-auto flex w-full max-w-4xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">
                    {{
                        props.receipt !== null
                            ? $t("purchasing.edit_receipt")
                            : $t("purchasing.create_receipt")
                    }}
                </h1>
                <p v-if="props.order !== null" class="mt-1 text-sm text-slate-500">
                    {{ props.order.document_number }}
                </p>
            </div>

            <form
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-4"
                @submit.prevent="submit"
            >
                <div class="flex flex-col gap-3">
                    <div
                        v-for="(line, index) in form.lines"
                        :key="index"
                        class="grid grid-cols-1 gap-3 rounded-lg border border-slate-200 p-3 sm:grid-cols-2 lg:grid-cols-[2fr_1fr_1fr] lg:items-end"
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
                                    {{ product.name_ar }} ({{ product.sku }})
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
                    </div>
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-700">
                        {{ $t("purchasing.notes") }}
                    </label>
                    <textarea
                        v-model="form.notes"
                        rows="2"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </div>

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
