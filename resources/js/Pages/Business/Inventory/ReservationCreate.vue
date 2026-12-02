<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";

// Stock reservation create form (F6.8).
const props = defineProps<{
    business: { id: number; name: string };
    warehouses: { id: number; name: string }[];
    products: { id: number; name_ar: string }[];
}>();

const form = useForm({
    warehouse_id: props.warehouses[0]?.id ?? 0,
    product_id: props.products[0]?.id ?? 0,
    quantity: "",
    expires_at: "",
    notes: "",
});

function submit(): void {
    form.post(`/businesses/${props.business.id}/inventory/reservations`);
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-3xl flex-col gap-6">
            <h1 class="text-2xl font-bold">{{ $t("stock.reservation") }}</h1>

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
                    v-model="form.quantity"
                    type="text"
                    inputmode="decimal"
                    :placeholder="$t('stock.quantity')"
                    class="rounded border p-2"
                />
                <input v-model="form.expires_at" type="datetime-local" class="rounded border p-2" />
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
