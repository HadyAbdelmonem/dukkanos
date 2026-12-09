<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";
import InventoryProductPicker from "../../../Components/Inventory/InventoryProductPicker.vue";

// Stock transfer create form (F6.5, Batch C): multi-line (the
// backend always accepted lines[]), live search + variant per
// line, available balance at the source, notes and quarantine
// warehouse fields, inline per-line errors.
const props = defineProps<{
    business: { id: number; name: string };
    warehouses: { id: number; name: string }[];
}>();

interface Line {
    product_id: number;
    variant_id: number | null;
    quantity: string;
}

const form = useForm({
    from_warehouse_id: props.warehouses[0]?.id ?? 0,
    to_warehouse_id: props.warehouses[1]?.id ?? props.warehouses[0]?.id ?? 0,
    quarantine_warehouse_id: null as number | null,
    in_transit: false,
    lines: [{ product_id: 0, variant_id: null, quantity: "0" }] as Line[],
    notes: "",
});

function addLine(): void {
    form.lines.push({ product_id: 0, variant_id: null, quantity: "0" });
}

function removeLine(index: number): void {
    if (form.lines.length === 1) {
        return;
    }
    form.lines.splice(index, 1);
}

function lineError(index: number, field: string): string | undefined {
    return (form.errors as Record<string, string>)[`lines.${index}.${field}`];
}

function submit(): void {
    form.post(`/businesses/${props.business.id}/inventory/transfers`);
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ $t("stock.transfer") }}</h1>
            </div>

            <form
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-4"
                @submit.prevent="submit"
            >
                <label class="block text-sm font-medium text-slate-700">
                    {{ $t("stock.from_warehouse") }}
                    <select
                        v-model="form.from_warehouse_id"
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
                        v-if="form.errors.from_warehouse_id"
                        class="mt-1 block text-sm font-normal text-red-600"
                    >
                        {{ form.errors.from_warehouse_id }}
                    </span>
                </label>
                <label class="block text-sm font-medium text-slate-700">
                    {{ $t("stock.to_warehouse") }}
                    <select
                        v-model="form.to_warehouse_id"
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
                        v-if="form.errors.to_warehouse_id"
                        class="mt-1 block text-sm font-normal text-red-600"
                    >
                        {{ form.errors.to_warehouse_id }}
                    </span>
                </label>
                <label class="block text-sm font-medium text-slate-700">
                    {{ $t("stock.quarantine_warehouse") }}
                    <select
                        v-model="form.quarantine_warehouse_id"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option :value="null">{{ $t("stock.no_quarantine_warehouse") }}</option>
                        <option
                            v-for="warehouse in props.warehouses"
                            :key="warehouse.id"
                            :value="warehouse.id"
                        >
                            {{ warehouse.name }}
                        </option>
                    </select>
                    <span
                        v-if="form.errors.quarantine_warehouse_id"
                        class="mt-1 block text-sm font-normal text-red-600"
                    >
                        {{ form.errors.quarantine_warehouse_id }}
                    </span>
                </label>

                <div
                    v-for="(line, index) in form.lines"
                    :key="index"
                    class="flex flex-col gap-3 rounded-lg border border-slate-200 p-3"
                >
                    <InventoryProductPicker
                        :business-id="props.business.id"
                        :product-id="line.product_id"
                        :variant-id="line.variant_id"
                        :warehouse-id="form.from_warehouse_id"
                        :error="lineError(index, 'product_id')"
                        :variant-error="lineError(index, 'variant_id')"
                        @update:product-id="line.product_id = $event"
                        @update:variant-id="line.variant_id = $event"
                    />
                    <div class="flex flex-wrap items-end gap-3">
                        <label class="block text-sm font-medium text-slate-700">
                            {{ $t("stock.quantity") }}
                            <input
                                v-model="line.quantity"
                                type="text"
                                inputmode="decimal"
                                class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm sm:w-48"
                            />
                            <span
                                v-if="lineError(index, 'quantity')"
                                class="mt-1 block text-sm font-normal text-red-600"
                            >
                                {{ lineError(index, "quantity") }}
                            </span>
                        </label>
                        <button
                            type="button"
                            :disabled="form.lines.length === 1"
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

                <label class="flex items-center gap-2 text-sm font-medium text-slate-700">
                    <input v-model="form.in_transit" type="checkbox" />
                    {{ $t("stock.statuses.in_transit") }}
                    <span v-if="form.errors.in_transit" class="text-sm font-normal text-red-600">
                        {{ form.errors.in_transit }}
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
