<script setup lang="ts">
import { computed, ref } from "vue";
import { money } from "../../../utils/format";
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";
import InventoryProductPicker from "../../../Components/Inventory/InventoryProductPicker.vue";
import {
    balanceFor,
    type InventoryLookupProduct,
} from "../../../Components/Inventory/inventoryTypes";

// Explicit cost adjustment (F6.7, Batch C): live search with
// variant, current average cost + quantity shown, and the value
// impact previewed before saving. No valuation policy change —
// the preview mirrors the server computation only.
const props = defineProps<{
    business: { id: number; name: string };
    warehouses: { id: number; name: string }[];
}>();

const form = useForm({
    warehouse_id: props.warehouses[0]?.id ?? 0,
    product_id: 0,
    variant_id: null as number | null,
    new_average_cost: "",
    notes: "",
});

const selected = ref<InventoryLookupProduct | null>(null);
const balance = computed(() => balanceFor(selected.value, form.warehouse_id, form.variant_id));
const valueImpact = computed(() => {
    const quantity = Number(balance.value?.on_hand ?? 0);
    const current = Number(balance.value?.average_cost ?? 0);
    const next = Number(form.new_average_cost);
    if (selected.value === null || form.new_average_cost === "" || !Number.isFinite(next)) {
        return null;
    }
    return quantity * (next - current);
});

function submit(): void {
    form.post(`/businesses/${props.business.id}/inventory/costs`);
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ $t("stock.cost_adjustment") }}</h1>
            </div>

            <form
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-4"
                @submit.prevent="submit"
            >
                <label class="block text-sm font-medium text-slate-700">
                    {{ $t("stock.warehouse") }}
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
                    <span
                        v-if="form.errors.warehouse_id"
                        class="mt-1 block text-sm font-normal text-red-600"
                    >
                        {{ form.errors.warehouse_id }}
                    </span>
                </label>
                <InventoryProductPicker
                    :business-id="props.business.id"
                    :product-id="form.product_id"
                    :variant-id="form.variant_id"
                    :warehouse-id="form.warehouse_id"
                    :error="form.errors.product_id"
                    :variant-error="form.errors.variant_id"
                    @update:product-id="form.product_id = $event"
                    @update:variant-id="form.variant_id = $event"
                    @select="selected = $event"
                />
                <p v-if="selected" class="text-sm text-slate-600">
                    {{ $t("stock.current_average_cost") }}:
                    <span class="font-medium">{{ money(balance?.average_cost ?? 0, null) }}</span>
                    · {{ $t("stock.quantity") }}:
                    <span class="font-medium">{{ balance?.on_hand ?? "0.000" }}</span>
                    <span v-if="selected.unit"> {{ selected.unit }}</span>
                </p>
                <label class="block text-sm font-medium text-slate-700">
                    {{ $t("stock.new_average_cost") }}
                    <input
                        v-model="form.new_average_cost"
                        type="text"
                        inputmode="decimal"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <span
                        v-if="valueImpact !== null"
                        class="mt-1 block text-sm font-normal text-slate-600"
                    >
                        {{ $t("stock.value_impact") }}:
                        <span class="font-medium">{{ money(valueImpact, null) }}</span>
                        — {{ $t("stock.value_impact_hint") }}
                    </span>
                    <span
                        v-if="form.errors.new_average_cost"
                        class="mt-1 block text-sm font-normal text-red-600"
                    >
                        {{ form.errors.new_average_cost }}
                    </span>
                </label>
                <label class="block text-sm font-medium text-slate-700">
                    {{ $t("app.notes") }}
                    <textarea
                        v-model="form.notes"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                    <span
                        v-if="form.errors.notes"
                        class="mt-1 block text-sm font-normal text-red-600"
                    >
                        {{ form.errors.notes }}
                    </span>
                </label>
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
