<script setup lang="ts">
import { computed, ref } from "vue";
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";

// Opening stock wizard (F6.3): per-line
// warehouse + product + quantity + unit
// cost, with a live review of the total
// value. One line per key; a key with any
// prior movement refuses (an adjustment
// corrects it instead).
interface Line {
    warehouse_id: number;
    product_id: number;
    variant_id: number | null;
    quantity: string;
    unit_cost: string;
}

const props = defineProps<{
    business: { id: number; name: string };
    warehouses: { id: number; name: string }[];
}>();

const lines = ref<Line[]>([
    {
        warehouse_id: props.warehouses[0]?.id ?? 0,
        product_id: 0,
        variant_id: null,
        quantity: "0",
        unit_cost: "0",
    },
]);

const total = computed(() =>
    lines.value
        .reduce((sum, line) => sum + Number(line.quantity) * Number(line.unit_cost), 0)
        .toFixed(4),
);

const form = useForm({ lines: lines.value });

function addLine(): void {
    lines.value.push({
        warehouse_id: props.warehouses[0]?.id ?? 0,
        product_id: 0,
        variant_id: null,
        quantity: "0",
        unit_cost: "0",
    });
}

function submit(): void {
    form.lines = lines.value;
    form.post(`/businesses/${props.business.id}/inventory/opening-stock`);
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-3xl flex-col gap-6">
            <h1 class="text-2xl font-bold">{{ $t("stock.opening_stock") }}</h1>

            <form class="flex flex-col gap-4" @submit.prevent="submit">
                <div v-for="(line, index) in lines" :key="index" class="flex gap-2">
                    <select v-model="line.warehouse_id" class="rounded border p-2">
                        <option
                            v-for="warehouse in props.warehouses"
                            :key="warehouse.id"
                            :value="warehouse.id"
                        >
                            {{ warehouse.name }}
                        </option>
                    </select>
                    <input
                        v-model.number="line.product_id"
                        type="number"
                        min="1"
                        :placeholder="$t('stock.product')"
                        class="rounded border p-2"
                    />
                    <input
                        v-model="line.quantity"
                        type="text"
                        inputmode="decimal"
                        :placeholder="$t('stock.quantity')"
                        class="rounded border p-2"
                    />
                    <input
                        v-model="line.unit_cost"
                        type="text"
                        inputmode="decimal"
                        :placeholder="$t('stock.unit_cost')"
                        class="rounded border p-2"
                    />
                </div>

                <button type="button" class="rounded border px-4 py-2" @click="addLine">
                    {{ $t("app.actions.add_line") }}
                </button>

                <p>{{ $t("stock.opening_stock") }}: {{ total }}</p>

                <button type="submit" class="rounded bg-cyan-700 px-4 py-2 text-white">
                    {{ $t("app.save") }}
                </button>
            </form>
        </div>
    </AppLayout>
</template>
