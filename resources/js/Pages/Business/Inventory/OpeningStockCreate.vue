<script setup lang="ts">
import { computed, ref } from "vue";
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";

// Opening stock wizard (F6.3): per-line
// warehouse + product + quantity + unit
// cost, with a live review of the total
// value. One line per key; a key with any
// prior movement refuses (an adjustment
// corrects it instead). The product is
// picked from a list (name + SKU), not
// typed by id.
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
    products: { id: number; name_ar: string; sku: string }[];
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

function removeLine(index: number): void {
    if (lines.value.length === 1) {
        return;
    }

    lines.value.splice(index, 1);
}

function submit(): void {
    form.lines = lines.value;
    form.post(`/businesses/${props.business.id}/inventory/opening-stock`);
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ $t("stock.opening_stock") }}</h1>
            </div>

            <form
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-3"
                @submit.prevent="submit"
            >
                <div
                    v-for="(line, index) in lines"
                    :key="index"
                    class="grid grid-cols-1 gap-3 rounded-lg border border-slate-200 p-3 sm:grid-cols-2 lg:grid-cols-[1fr_2fr_1fr_1fr_auto] lg:items-end"
                >
                    <div>
                        <label class="block text-sm font-medium text-slate-700">
                            {{ $t("stock.warehouse") }}
                        </label>
                        <select
                            v-model="line.warehouse_id"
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
                            {{ $t("stock.product") }}
                        </label>
                        <select
                            v-model="line.product_id"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option :value="0" disabled>
                                {{ $t("stock.choose_product") }}
                            </option>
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
                            {{ $t("stock.quantity") }}
                        </label>
                        <input
                            v-model="line.quantity"
                            type="text"
                            inputmode="decimal"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700">
                            {{ $t("stock.unit_cost") }}
                        </label>
                        <input
                            v-model="line.unit_cost"
                            type="text"
                            inputmode="decimal"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </div>
                    <button
                        type="button"
                        :disabled="lines.length === 1"
                        class="rounded-lg border border-red-300 px-3 py-2 text-sm font-medium text-red-700 hover:bg-red-50 disabled:opacity-50"
                        @click="removeLine(index)"
                    >
                        {{ $t("app.actions.remove") }}
                    </button>
                </div>

                <p v-for="(message, key) in form.errors" :key="key" class="text-sm text-red-600">
                    {{ message }}
                </p>

                <button
                    type="button"
                    class="self-start rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    @click="addLine"
                >
                    {{ $t("app.actions.add_line") }}
                </button>

                <p class="text-base font-semibold">{{ $t("stock.opening_stock") }}: {{ total }}</p>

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
