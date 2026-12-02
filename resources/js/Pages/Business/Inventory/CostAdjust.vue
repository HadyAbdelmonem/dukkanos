<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";

// Explicit cost adjustment (F6.7): set a
// new average cost for one key.
const props = defineProps<{
    business: { id: number; name: string };
    warehouses: { id: number; name: string }[];
    products: { id: number; name_ar: string }[];
}>();

const form = useForm({
    warehouse_id: props.warehouses[0]?.id ?? 0,
    product_id: props.products[0]?.id ?? 0,
    new_average_cost: "",
    notes: "",
});

function submit(): void {
    form.post(`/businesses/${props.business.id}/inventory/costs`);
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-3xl flex-col gap-6">
            <h1 class="text-2xl font-bold">{{ $t("stock.cost_adjustment") }}</h1>

            <form class="flex flex-col gap-4" @submit.prevent="submit">
                <select v-model="form.warehouse_id" class="rounded border p-2">
                    <option
                        v-for="warehouse in props.warehouses"
                        :key="warehouse.id"
                        :value="warehouse.id"
                    >
                        {{ warehouse.name }}
                    </option>
                </select>
                <select v-model="form.product_id" class="rounded border p-2">
                    <option v-for="product in props.products" :key="product.id" :value="product.id">
                        {{ product.name_ar }}
                    </option>
                </select>
                <input
                    v-model="form.new_average_cost"
                    type="text"
                    inputmode="decimal"
                    :placeholder="$t('stock.new_average_cost')"
                    class="rounded border p-2"
                />
                <textarea
                    v-model="form.notes"
                    :placeholder="$t('app.notes')"
                    class="rounded border p-2"
                />
                <button type="submit" class="rounded bg-cyan-700 px-4 py-2 text-white">
                    {{ $t("app.save") }}
                </button>
            </form>
        </div>
    </AppLayout>
</template>
