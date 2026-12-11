<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";
import { useFocusFirstError } from "../../../composables/useFocusFirstError";

// Create a product (F3.1).
const props = defineProps<{
    business: { id: number; name: string };
    categories: { id: number; name_ar: string }[];
    brands: { id: number; name: string }[];
    units: { id: number; name_ar: string; symbol: string }[];
    suppliers: { id: number; name: string }[];
    canManagePrices: boolean;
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
    base_unit_id: "" as string | number,
    // type=number input: Vue casts the typed value to a number.
    sale_price: "" as string | number,
});

const { focusFirstError } = useFocusFirstError();

function submit(): void {
    form.transform((data) => ({
        ...data,
        brand_id: data.brand_id === "" ? null : data.brand_id,
        default_supplier_id: data.default_supplier_id === "" ? null : data.default_supplier_id,
        base_unit_id: data.base_unit_id === "" ? null : data.base_unit_id,
        sale_price: String(data.sale_price).trim() === "" ? null : String(data.sale_price).trim(),
    })).post(`/businesses/${props.business.id}/products`, { onError: focusFirstError });
}
</script>

<template>
    <AppLayout :title="$t('catalog.create_product')">
        <div class="mx-auto flex w-full max-w-3xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ $t("catalog.create_product") }}</h1>
            </div>

            <form
                novalidate
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-3"
                @submit.prevent="submit"
            >
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label for="name_ar" class="block text-sm font-medium text-slate-700">
                            {{ $t("catalog.name_ar") }}
                        </label>
                        <input
                            id="name_ar"
                            v-model="form.name_ar"
                            type="text"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <p v-if="form.errors.name_ar" class="mt-1 text-sm text-red-600">
                            {{ form.errors.name_ar }}
                        </p>
                    </div>
                    <div>
                        <label for="name_en" class="block text-sm font-medium text-slate-700">
                            {{ $t("catalog.name_en") }}
                        </label>
                        <input
                            id="name_en"
                            v-model="form.name_en"
                            type="text"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <p v-if="form.errors.name_en" class="mt-1 text-sm text-red-600">
                            {{ form.errors.name_en }}
                        </p>
                    </div>
                    <div>
                        <label for="category_id" class="block text-sm font-medium text-slate-700">
                            {{ $t("catalog.category") }}
                        </label>
                        <select
                            id="category_id"
                            v-model="form.category_id"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option value="" disabled>
                                {{ $t("catalog.category") }}
                            </option>
                            <option
                                v-for="category in categories"
                                :key="category.id"
                                :value="category.id"
                            >
                                {{ category.name_ar }}
                            </option>
                        </select>
                        <p v-if="form.errors.category_id" class="mt-1 text-sm text-red-600">
                            {{ form.errors.category_id }}
                        </p>
                    </div>
                    <div>
                        <label for="brand_id" class="block text-sm font-medium text-slate-700">
                            {{ $t("catalog.brand") }}
                        </label>
                        <select
                            id="brand_id"
                            v-model="form.brand_id"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option value="">{{ $t("catalog.no_brand") }}</option>
                            <option v-for="brand in brands" :key="brand.id" :value="brand.id">
                                {{ brand.name }}
                            </option>
                        </select>
                        <p v-if="form.errors.brand_id" class="mt-1 text-sm text-red-600">
                            {{ form.errors.brand_id }}
                        </p>
                    </div>
                    <div>
                        <label for="sku" class="block text-sm font-medium text-slate-700">
                            {{ $t("catalog.sku") }}
                        </label>
                        <input
                            id="sku"
                            v-model="form.sku"
                            type="text"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <p v-if="form.errors.sku" class="mt-1 text-sm text-red-600">
                            {{ form.errors.sku }}
                        </p>
                    </div>
                    <div>
                        <label for="barcode" class="block text-sm font-medium text-slate-700">
                            {{ $t("catalog.barcode") }}
                        </label>
                        <input
                            id="barcode"
                            v-model="form.barcode"
                            type="text"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <p v-if="form.errors.barcode" class="mt-1 text-sm text-red-600">
                            {{ form.errors.barcode }}
                        </p>
                    </div>
                    <div>
                        <label
                            for="scale_item_code"
                            class="block text-sm font-medium text-slate-700"
                        >
                            {{ $t("catalog.scale_item_code") }}
                        </label>
                        <input
                            id="scale_item_code"
                            v-model="form.scale_item_code"
                            type="text"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <p v-if="form.errors.scale_item_code" class="mt-1 text-sm text-red-600">
                            {{ form.errors.scale_item_code }}
                        </p>
                    </div>
                    <div>
                        <label for="tax_class" class="block text-sm font-medium text-slate-700">
                            {{ $t("catalog.tax_class") }}
                        </label>
                        <select
                            id="tax_class"
                            v-model="form.tax_class"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option value="standard">
                                {{ $t("catalog.tax_class_standard") }}
                            </option>
                            <option value="exempt">{{ $t("catalog.tax_class_exempt") }}</option>
                            <option value="zero_rated">
                                {{ $t("catalog.tax_class_zero_rated") }}
                            </option>
                        </select>
                        <p v-if="form.errors.tax_class" class="mt-1 text-sm text-red-600">
                            {{ form.errors.tax_class }}
                        </p>
                    </div>
                    <div>
                        <label for="product_type" class="block text-sm font-medium text-slate-700">
                            {{ $t("catalog.product_type") }}
                        </label>
                        <select
                            id="product_type"
                            v-model="form.product_type"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option value="stock">{{ $t("catalog.type_stock") }}</option>
                            <option value="service">
                                {{ $t("catalog.type_service") }}
                            </option>
                            <option value="variant">
                                {{ $t("catalog.type_variant") }}
                            </option>
                        </select>
                        <p v-if="form.errors.product_type" class="mt-1 text-sm text-red-600">
                            {{ form.errors.product_type }}
                        </p>
                    </div>
                    <div>
                        <label for="base_unit_id" class="block text-sm font-medium text-slate-700">
                            {{ $t("catalog.base_unit") }}
                        </label>
                        <select
                            id="base_unit_id"
                            v-model="form.base_unit_id"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option value="" disabled>{{ $t("catalog.base_unit") }}</option>
                            <option v-for="unit in units" :key="unit.id" :value="unit.id">
                                {{ unit.name_ar }} ({{ unit.symbol }})
                            </option>
                        </select>
                        <p v-if="units.length === 0" class="mt-1 text-sm text-amber-700">
                            {{ $t("catalog.no_units_hint") }}
                        </p>
                        <p v-if="form.errors.base_unit_id" class="mt-1 text-sm text-red-600">
                            {{ form.errors.base_unit_id }}
                        </p>
                    </div>
                    <div v-if="canManagePrices">
                        <label for="sale_price" class="block text-sm font-medium text-slate-700">
                            {{ $t("catalog.sale_price") }}
                        </label>
                        <input
                            id="sale_price"
                            v-model="form.sale_price"
                            type="number"
                            min="0"
                            step="0.0001"
                            inputmode="decimal"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <p class="mt-1 text-sm text-slate-500">
                            {{ $t("catalog.sale_price_hint") }}
                        </p>
                        <p v-if="form.errors.sale_price" class="mt-1 text-sm text-red-600">
                            {{ form.errors.sale_price }}
                        </p>
                    </div>
                    <div>
                        <label
                            for="default_supplier_id"
                            class="block text-sm font-medium text-slate-700"
                        >
                            {{ $t("catalog.default_supplier") }}
                        </label>
                        <select
                            id="default_supplier_id"
                            v-model="form.default_supplier_id"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option value="">{{ $t("catalog.no_supplier") }}</option>
                            <option
                                v-for="supplier in suppliers"
                                :key="supplier.id"
                                :value="supplier.id"
                            >
                                {{ supplier.name }}
                            </option>
                        </select>
                        <p v-if="form.errors.default_supplier_id" class="mt-1 text-sm text-red-600">
                            {{ form.errors.default_supplier_id }}
                        </p>
                    </div>
                    <div>
                        <label for="minimum_stock" class="block text-sm font-medium text-slate-700">
                            {{ $t("catalog.minimum_stock") }}
                        </label>
                        <input
                            id="minimum_stock"
                            v-model="form.minimum_stock"
                            type="number"
                            min="0"
                            step="0.001"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <p v-if="form.errors.minimum_stock" class="mt-1 text-sm text-red-600">
                            {{ form.errors.minimum_stock }}
                        </p>
                    </div>
                    <div>
                        <label
                            for="reorder_quantity"
                            class="block text-sm font-medium text-slate-700"
                        >
                            {{ $t("catalog.reorder_quantity") }}
                        </label>
                        <input
                            id="reorder_quantity"
                            v-model="form.reorder_quantity"
                            type="number"
                            min="0"
                            step="0.001"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <p v-if="form.errors.reorder_quantity" class="mt-1 text-sm text-red-600">
                            {{ form.errors.reorder_quantity }}
                        </p>
                    </div>
                    <div>
                        <label for="weight_kg" class="block text-sm font-medium text-slate-700">
                            {{ $t("catalog.weight_kg") }}
                        </label>
                        <input
                            id="weight_kg"
                            v-model="form.weight_kg"
                            type="number"
                            min="0"
                            step="0.001"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <p v-if="form.errors.weight_kg" class="mt-1 text-sm text-red-600">
                            {{ form.errors.weight_kg }}
                        </p>
                    </div>
                    <div>
                        <label for="volume_m3" class="block text-sm font-medium text-slate-700">
                            {{ $t("catalog.volume_m3") }}
                        </label>
                        <input
                            id="volume_m3"
                            v-model="form.volume_m3"
                            type="number"
                            min="0"
                            step="0.000001"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <p v-if="form.errors.volume_m3" class="mt-1 text-sm text-red-600">
                            {{ form.errors.volume_m3 }}
                        </p>
                    </div>
                </div>
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                >
                    {{ $t("catalog.create_product") }}
                </button>
            </form>
        </div>
    </AppLayout>
</template>
