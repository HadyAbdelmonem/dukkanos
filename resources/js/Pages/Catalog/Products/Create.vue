<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";

// Create a product (F3.1).
const props = defineProps<{
    business: { id: number; name: string };
    categories: { id: number; name_ar: string }[];
    brands: { id: number; name: string }[];
}>();

const form = useForm({
    name_ar: "",
    name_en: "",
    category_id: "" as string | number,
    brand_id: "" as string | number,
    sku: "",
    barcode: "",
    scale_item_code: "",
    tax_class: "exempt",
    product_type: "stock",
    minimum_stock: "0",
    reorder_quantity: "0",
    weight_kg: "0",
    volume_m3: "0",
    default_supplier_id: "" as string | number,
});

function submit(): void {
    form.transform((data) => ({
        ...data,
        brand_id: data.brand_id === "" ? null : data.brand_id,
        default_supplier_id: data.default_supplier_id === "" ? null : data.default_supplier_id,
    })).post(`/businesses/${props.business.id}/products`);
}
</script>

<template>
    <AppLayout :title="$t('catalog.create_product')">
        <h1>{{ $t("catalog.create_product") }}</h1>

        <form @submit.prevent="submit">
            <label>
                {{ $t("catalog.name_ar") }}
                <input v-model="form.name_ar" type="text" required />
            </label>
            <div v-if="form.errors.name_ar">{{ form.errors.name_ar }}</div>
            <label>
                {{ $t("catalog.name_en") }}
                <input v-model="form.name_en" type="text" />
            </label>
            <div v-if="form.errors.name_en">{{ form.errors.name_en }}</div>
            <label>
                {{ $t("catalog.category") }}
                <select v-model="form.category_id" required>
                    <option value="" disabled>
                        {{ $t("catalog.category") }}
                    </option>
                    <option v-for="category in categories" :key="category.id" :value="category.id">
                        {{ category.name_ar }}
                    </option>
                </select>
            </label>
            <div v-if="form.errors.category_id">
                {{ form.errors.category_id }}
            </div>
            <label>
                {{ $t("catalog.brand") }}
                <select v-model="form.brand_id">
                    <option value="">{{ $t("catalog.no_supplier") }}</option>
                    <option v-for="brand in brands" :key="brand.id" :value="brand.id">
                        {{ brand.name }}
                    </option>
                </select>
            </label>
            <div v-if="form.errors.brand_id">{{ form.errors.brand_id }}</div>
            <label>
                {{ $t("catalog.sku") }}
                <input v-model="form.sku" type="text" required />
            </label>
            <div v-if="form.errors.sku">{{ form.errors.sku }}</div>
            <label>
                {{ $t("catalog.barcode") }}
                <input v-model="form.barcode" type="text" />
            </label>
            <div v-if="form.errors.barcode">{{ form.errors.barcode }}</div>
            <label>
                {{ $t("catalog.scale_item_code") }}
                <input v-model="form.scale_item_code" type="text" />
            </label>
            <div v-if="form.errors.scale_item_code">{{ form.errors.scale_item_code }}</div>
            <label>
                {{ $t("catalog.tax_class") }}
                <select v-model="form.tax_class">
                    <option value="standard">{{ $t("catalog.tax_class_standard") }}</option>
                    <option value="exempt">{{ $t("catalog.tax_class_exempt") }}</option>
                    <option value="zero_rated">{{ $t("catalog.tax_class_zero_rated") }}</option>
                </select>
            </label>
            <div v-if="form.errors.tax_class">{{ form.errors.tax_class }}</div>
            <label>
                {{ $t("catalog.product_type") }}
                <select v-model="form.product_type">
                    <option value="stock">{{ $t("catalog.type_stock") }}</option>
                    <option value="service">
                        {{ $t("catalog.type_service") }}
                    </option>
                    <option value="variant">
                        {{ $t("catalog.type_variant") }}
                    </option>
                </select>
            </label>
            <div v-if="form.errors.product_type">
                {{ form.errors.product_type }}
            </div>
            <label>
                {{ $t("catalog.minimum_stock") }}
                <input v-model="form.minimum_stock" type="number" min="0" step="0.001" />
            </label>
            <div v-if="form.errors.minimum_stock">
                {{ form.errors.minimum_stock }}
            </div>
            <label>
                {{ $t("catalog.reorder_quantity") }}
                <input v-model="form.reorder_quantity" type="number" min="0" step="0.001" />
            </label>
            <div v-if="form.errors.reorder_quantity">
                {{ form.errors.reorder_quantity }}
            </div>
            <label>
                {{ $t("catalog.weight_kg") }}
                <input v-model="form.weight_kg" type="number" min="0" step="0.001" />
            </label>
            <div v-if="form.errors.weight_kg">
                {{ form.errors.weight_kg }}
            </div>
            <label>
                {{ $t("catalog.volume_m3") }}
                <input v-model="form.volume_m3" type="number" min="0" step="0.000001" />
            </label>
            <div v-if="form.errors.volume_m3">
                {{ form.errors.volume_m3 }}
            </div>
            <button type="submit" :disabled="form.processing">
                {{ $t("catalog.create_product") }}
            </button>
        </form>
    </AppLayout>
</template>
