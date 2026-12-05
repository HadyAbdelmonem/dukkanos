<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";

// Edit a product (F3.1).
const props = defineProps<{
    business: { id: number; name: string };
    product: {
        id: number;
        name_ar: string;
        name_en: string | null;
        category_id: number;
        brand_id: number | null;
        sku: string;
        barcode: string | null;
        scale_item_code: string | null;
        tax_class: string;
        product_type: string;
        minimum_stock: string;
        reorder_quantity: string;
        weight_kg: string;
        volume_m3: string;
        default_supplier_id: number | null;
    };
    categories: { id: number; name_ar: string }[];
    brands: { id: number; name: string }[];
}>();

const form = useForm({
    name_ar: props.product.name_ar,
    name_en: props.product.name_en ?? "",
    category_id: props.product.category_id,
    brand_id: (props.product.brand_id ?? "") as string | number,
    sku: props.product.sku,
    barcode: props.product.barcode ?? "",
    scale_item_code: props.product.scale_item_code ?? "",
    tax_class: props.product.tax_class,
    product_type: props.product.product_type,
    minimum_stock: props.product.minimum_stock,
    reorder_quantity: props.product.reorder_quantity,
    weight_kg: props.product.weight_kg,
    volume_m3: props.product.volume_m3,
});

function submit(): void {
    form.transform((data) => ({
        ...data,
        brand_id: data.brand_id === "" ? null : data.brand_id,
    })).patch(`/businesses/${props.business.id}/products/${props.product.id}`);
}
</script>

<template>
    <AppLayout :title="$t('catalog.edit_product')">
        <h1>{{ $t("catalog.edit_product") }}</h1>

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
            <div v-if="form.errors.reorder_quantity">
                {{ form.errors.reorder_quantity }}
            </div>
            <button type="submit" :disabled="form.processing">
                {{ $t("app.save") }}
            </button>
        </form>
    </AppLayout>
</template>
