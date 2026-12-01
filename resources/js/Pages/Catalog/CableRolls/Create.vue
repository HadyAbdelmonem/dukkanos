<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";

// Create a cable roll (F3.12): the roll code is
// issued by the server; the remaining length starts
// equal to the original and the cost per meter is
// computed once.
const props = defineProps<{
    business: { id: number; name: string };
    products: { id: number; name_ar: string; sku: string }[];
}>();

const form = useForm({
    product_id: "",
    barcode: "",
    original_length_m: "",
    total_cost: "",
    supplier_id: "",
    receipt_reference: "",
    warehouse_name: "",
});

function submit(): void {
    form.transform((data) => ({
        ...data,
        product_id: Number(data.product_id),
        supplier_id: data.supplier_id.trim() === "" ? null : Number(data.supplier_id),
        warehouse_name: data.warehouse_name.trim() === "" ? null : data.warehouse_name.trim(),
    })).post(`/businesses/${props.business.id}/catalog/cable-rolls`, {
        preserveScroll: true,
    });
}
</script>

<template>
    <AppLayout>
        <h1>{{ $t("catalog.cable_roll") }}</h1>

        <form @submit.prevent="submit">
            <label>
                {{ $t("catalog.product") }}
                <select v-model="form.product_id" required>
                    <option value="" disabled>{{ $t("catalog.product") }}</option>
                    <option v-for="product in props.products" :key="product.id" :value="product.id">
                        {{ product.name_ar }} ({{ product.sku }})
                    </option>
                </select>
            </label>
            <div v-if="form.errors.product_id">{{ form.errors.product_id }}</div>
            <label>
                {{ $t("catalog.barcode") }}
                <input v-model="form.barcode" type="text" />
            </label>
            <div v-if="form.errors.barcode">{{ form.errors.barcode }}</div>
            <label>
                {{ $t("catalog.original_length_m") }}
                <input
                    v-model="form.original_length_m"
                    type="number"
                    step="0.001"
                    min="0"
                    required
                />
            </label>
            <div v-if="form.errors.original_length_m">{{ form.errors.original_length_m }}</div>
            <label>
                {{ $t("catalog.total_cost") }}
                <input v-model="form.total_cost" type="number" step="0.0001" min="0" required />
            </label>
            <div v-if="form.errors.total_cost">{{ form.errors.total_cost }}</div>
            <label>
                {{ $t("catalog.supplier_id") }}
                <input v-model="form.supplier_id" type="text" />
            </label>
            <label>
                {{ $t("catalog.receipt_reference") }}
                <input v-model="form.receipt_reference" type="text" />
            </label>
            <label>
                {{ $t("catalog.warehouse_name") }}
                <input v-model="form.warehouse_name" type="text" />
            </label>
            <button type="submit" :disabled="form.processing">
                {{ $t("app.actions.save") }}
            </button>
        </form>
    </AppLayout>
</template>
