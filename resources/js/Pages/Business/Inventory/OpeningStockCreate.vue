<script setup lang="ts">
import { computed, ref } from "vue";
import { money } from "../../../utils/format";
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";
import InventoryProductPicker from "../../../Components/Inventory/InventoryProductPicker.vue";

// Opening stock wizard (F6.3, Batch C): per-line warehouse +
// live product search with variant/unit + quantity + unit cost,
// per-line inline errors, explained total. One line per key; a
// key with any prior movement refuses (an adjustment corrects
// it instead).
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

function blankLine(): Line {
    return {
        warehouse_id: props.warehouses[0]?.id ?? 0,
        product_id: 0,
        variant_id: null,
        quantity: "0",
        unit_cost: "0",
    };
}

const lines = ref<Line[]>([blankLine()]);

const total = computed(() =>
    lines.value.reduce((sum, line) => sum + Number(line.quantity) * Number(line.unit_cost), 0),
);

const form = useForm({ lines: lines.value });

function addLine(): void {
    lines.value.push(blankLine());
}

function removeLine(index: number): void {
    if (lines.value.length === 1) {
        return;
    }
    lines.value.splice(index, 1);
}

function lineError(index: number, field: string): string | undefined {
    return (form.errors as Record<string, string>)[`lines.${index}.${field}`];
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
                    class="flex flex-col gap-3 rounded-lg border border-slate-200 p-3"
                >
                    <label class="block text-sm font-medium text-slate-700">
                        {{ $t("stock.warehouse") }}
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
                        <span
                            v-if="lineError(index, 'warehouse_id')"
                            class="mt-1 block text-sm font-normal text-red-600"
                        >
                            {{ lineError(index, "warehouse_id") }}
                        </span>
                    </label>
                    <InventoryProductPicker
                        :business-id="props.business.id"
                        :product-id="line.product_id"
                        :variant-id="line.variant_id"
                        :warehouse-id="line.warehouse_id"
                        :show-stock="false"
                        :error="lineError(index, 'product_id')"
                        :variant-error="lineError(index, 'variant_id')"
                        @update:product-id="line.product_id = $event"
                        @update:variant-id="line.variant_id = $event"
                    />
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-[1fr_1fr_auto] sm:items-end">
                        <label class="block text-sm font-medium text-slate-700">
                            {{ $t("stock.quantity") }}
                            <input
                                v-model="line.quantity"
                                type="text"
                                inputmode="decimal"
                                class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                            />
                            <span
                                v-if="lineError(index, 'quantity')"
                                class="mt-1 block text-sm font-normal text-red-600"
                            >
                                {{ lineError(index, "quantity") }}
                            </span>
                        </label>
                        <label class="block text-sm font-medium text-slate-700">
                            {{ $t("stock.unit_cost") }}
                            <input
                                v-model="line.unit_cost"
                                type="text"
                                inputmode="decimal"
                                class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                            />
                            <span
                                v-if="lineError(index, 'unit_cost')"
                                class="mt-1 block text-sm font-normal text-red-600"
                            >
                                {{ lineError(index, "unit_cost") }}
                            </span>
                        </label>
                        <button
                            type="button"
                            :disabled="lines.length === 1"
                            class="rounded-lg border border-red-300 px-3 py-2 text-sm font-medium text-red-700 hover:bg-red-50 disabled:opacity-50"
                            @click="removeLine(index)"
                        >
                            {{ $t("app.actions.remove") }}
                        </button>
                    </div>
                </div>

                <p v-if="form.errors.lines" class="text-sm text-red-600">{{ form.errors.lines }}</p>

                <button
                    type="button"
                    class="self-start rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    @click="addLine"
                >
                    {{ $t("app.actions.add_line") }}
                </button>

                <div>
                    <p class="text-base font-semibold">
                        {{ $t("stock.opening_total_value") }}: {{ money(total, null) }}
                    </p>
                    <p class="text-sm text-slate-500">{{ $t("stock.opening_total_hint") }}</p>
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
