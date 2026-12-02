<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";

// Stock transfer create form (F6.5):
// source + destination warehouse, one
// line (product + quantity), in-transit
// flag.
const props = defineProps<{
    business: { id: number; name: string };
    warehouses: { id: number; name: string }[];
}>();

const form = useForm({
    from_warehouse_id: props.warehouses[0]?.id ?? 0,
    to_warehouse_id: props.warehouses[1]?.id ?? props.warehouses[0]?.id ?? 0,
    quarantine_warehouse_id: null as number | null,
    in_transit: false,
    lines: [
        {
            product_id: 0,
            variant_id: null as number | null,
            quantity: "0",
        },
    ],
    notes: "",
});

function submit(): void {
    form.post(`/businesses/${props.business.id}/inventory/transfers`);
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-3xl flex-col gap-6">
            <h1 class="text-2xl font-bold">{{ $t("stock.transfer") }}</h1>

            <form class="flex flex-col gap-4" @submit.prevent="submit">
                <select v-model="form.from_warehouse_id" class="rounded border p-2">
                    <option
                        v-for="warehouse in props.warehouses"
                        :key="warehouse.id"
                        :value="warehouse.id"
                    >
                        {{ warehouse.name }}
                    </option>
                </select>
                <select v-model="form.to_warehouse_id" class="rounded border p-2">
                    <option
                        v-for="warehouse in props.warehouses"
                        :key="warehouse.id"
                        :value="warehouse.id"
                    >
                        {{ warehouse.name }}
                    </option>
                </select>
                <input
                    v-model.number="form.lines[0].product_id"
                    type="number"
                    min="1"
                    :placeholder="$t('stock.product')"
                    class="rounded border p-2"
                />
                <input
                    v-model="form.lines[0].quantity"
                    type="text"
                    inputmode="decimal"
                    :placeholder="$t('stock.quantity')"
                    class="rounded border p-2"
                />
                <label class="flex items-center gap-2">
                    <input v-model="form.in_transit" type="checkbox" />
                    {{ $t("stock.statuses.in_transit") }}
                </label>
                <button type="submit" class="rounded bg-cyan-700 px-4 py-2 text-white">
                    {{ $t("app.save") }}
                </button>
            </form>
        </div>
    </AppLayout>
</template>
