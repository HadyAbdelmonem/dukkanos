<script setup lang="ts">
import { computed } from "vue";
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";

// Purchase order form (F7.2): one form for
// create and edit. Lines are dynamic rows;
// the unit select lists the chosen product's
// units (the base unit is the default). The
// order carries no freight, discount or tax
// — those live on the invoice.
type LineInput = {
    product_id: number;
    variant_id: number | null;
    unit_id: number | null;
    unit_quantity: string;
    unit_cost: string;
};

type StoredLine = {
    product_id: number;
    variant_id: number | null;
    unit_id: number | null;
    unit_quantity: string;
    unit_cost: string;
};

const props = defineProps<{
    business: { id: number; name: string };
    order: {
        id: number;
        supplier_id: number;
        warehouse_id: number | null;
        branch_id: number | null;
        notes: string | null;
        lines: StoredLine[];
    } | null;
    suppliers: { id: number; name: string }[];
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
}>();

const form = useForm({
    supplier_id: props.order?.supplier_id ?? props.suppliers[0]?.id ?? 0,
    warehouse_id: props.order?.warehouse_id ?? props.warehouses[0]?.id ?? null,
    branch_id: props.order?.branch_id ?? null,
    notes: props.order?.notes ?? "",
    lines: (props.order !== null
        ? props.order.lines.map((line) => ({
              product_id: line.product_id,
              variant_id: line.variant_id,
              unit_id: line.unit_id,
              unit_quantity: line.unit_quantity,
              unit_cost: line.unit_cost,
          }))
        : [
              {
                  product_id: 0,
                  variant_id: null,
                  unit_id: null,
                  unit_quantity: "1",
                  unit_cost: "0",
              },
          ]) as LineInput[],
});

function unitsFor(productId: number) {
    return props.productUnits.filter((unit) => unit.product_id === productId);
}

function addLine(): void {
    form.lines.push({
        product_id: 0,
        variant_id: null,
        unit_id: null,
        unit_quantity: "1",
        unit_cost: "0",
    });
}

function removeLine(index: number): void {
    if (form.lines.length > 1) {
        form.lines.splice(index, 1);
    }
}

const estimatedTotal = computed(() =>
    form.lines
        .reduce(
            (sum, line) => sum + Number(line.unit_quantity || 0) * Number(line.unit_cost || 0),
            0,
        )
        .toFixed(2),
);

function submit(): void {
    if (props.order !== null) {
        form.put(`/businesses/${props.business.id}/purchasing/orders/${props.order.id}`);
    } else {
        form.post(`/businesses/${props.business.id}/purchasing/orders`);
    }
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-4xl flex-col gap-6">
            <h1 class="text-2xl font-bold">
                {{
                    props.order !== null
                        ? $t("purchasing.edit_order")
                        : $t("purchasing.create_order")
                }}
            </h1>

            <form class="flex flex-col gap-4" @submit.prevent="submit">
                <select v-model="form.supplier_id" class="rounded border p-2">
                    <option
                        v-for="supplier in props.suppliers"
                        :key="supplier.id"
                        :value="supplier.id"
                    >
                        {{ supplier.name }}
                    </option>
                </select>

                <select v-model="form.warehouse_id" class="rounded border p-2">
                    <option :value="null">{{ $t("purchasing.warehouse") }}</option>
                    <option
                        v-for="warehouse in props.warehouses"
                        :key="warehouse.id"
                        :value="warehouse.id"
                    >
                        {{ warehouse.name }}
                    </option>
                </select>

                <select v-model="form.branch_id" class="rounded border p-2">
                    <option :value="null">{{ $t("purchasing.branch") }}</option>
                    <option v-for="branch in props.branches" :key="branch.id" :value="branch.id">
                        {{ branch.name_ar }}
                    </option>
                </select>

                <div class="flex flex-col gap-2">
                    <div
                        v-for="(line, index) in form.lines"
                        :key="index"
                        class="flex flex-wrap items-center gap-2 rounded border p-2"
                    >
                        <select v-model="line.product_id" class="rounded border p-2">
                            <option :value="0">{{ $t("purchasing.product") }}</option>
                            <option
                                v-for="product in props.products"
                                :key="product.id"
                                :value="product.id"
                            >
                                {{ product.name_ar }} ({{ product.sku }})
                            </option>
                        </select>

                        <select v-model="line.unit_id" class="rounded border p-2">
                            <option :value="null">{{ $t("purchasing.unit") }}</option>
                            <option
                                v-for="unit in unitsFor(line.product_id)"
                                :key="unit.unit_id"
                                :value="unit.unit_id"
                            >
                                {{ unit.unit_name }}
                            </option>
                        </select>

                        <input
                            v-model="line.unit_quantity"
                            type="number"
                            step="0.001"
                            min="0"
                            class="w-24 rounded border p-2"
                            :placeholder="$t('purchasing.quantity')"
                        />

                        <input
                            v-model="line.unit_cost"
                            type="number"
                            step="0.0001"
                            min="0"
                            class="w-28 rounded border p-2"
                            :placeholder="$t('purchasing.unit_cost')"
                        />

                        <button
                            type="button"
                            class="rounded border px-2 py-1 text-red-700"
                            @click="removeLine(index)"
                        >
                            ×
                        </button>
                    </div>

                    <button
                        type="button"
                        class="self-start rounded border px-3 py-1"
                        @click="addLine"
                    >
                        + {{ $t("purchasing.lines") }}
                    </button>
                </div>

                <textarea
                    v-model="form.notes"
                    class="rounded border p-2"
                    :placeholder="$t('purchasing.notes')"
                />

                <p>{{ $t("purchasing.total_amount") }}: {{ estimatedTotal }}</p>

                <div class="flex gap-2">
                    <button
                        type="submit"
                        class="rounded bg-cyan-700 px-4 py-2 text-white"
                        :disabled="form.processing"
                    >
                        {{ $t("app.save") }}
                    </button>
                </div>
            </form>
        </div>
    </AppLayout>
</template>
