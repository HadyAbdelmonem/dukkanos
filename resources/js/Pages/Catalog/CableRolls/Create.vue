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
    suppliers: { id: number; name: string }[];
}>();

const form = useForm({
    product_id: "",
    barcode: "",
    original_length_m: "",
    total_cost: "",
    supplier_id: "" as string | number,
    receipt_reference: "",
    warehouse_name: "",
});

function submit(): void {
    form.transform((data) => ({
        ...data,
        product_id: Number(data.product_id),
        supplier_id: data.supplier_id === "" ? null : Number(data.supplier_id),
        warehouse_name: data.warehouse_name.trim() === "" ? null : data.warehouse_name.trim(),
    })).post(`/businesses/${props.business.id}/catalog/cable-rolls`, {
        preserveScroll: true,
    });
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex w-full max-w-3xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ $t("catalog.cable_roll") }}</h1>
            </div>

            <form
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-3"
                @submit.prevent="submit"
            >
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label for="product_id" class="block text-sm font-medium text-slate-700">
                            {{ $t("catalog.product") }}
                        </label>
                        <select
                            id="product_id"
                            v-model="form.product_id"
                            required
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option value="" disabled>{{ $t("catalog.product") }}</option>
                            <option
                                v-for="product in props.products"
                                :key="product.id"
                                :value="product.id"
                            >
                                {{ product.name_ar }} ({{ product.sku }})
                            </option>
                        </select>
                        <p v-if="form.errors.product_id" class="mt-1 text-sm text-red-600">
                            {{ form.errors.product_id }}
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
                            for="original_length_m"
                            class="block text-sm font-medium text-slate-700"
                        >
                            {{ $t("catalog.original_length_m") }}
                        </label>
                        <input
                            id="original_length_m"
                            v-model="form.original_length_m"
                            type="number"
                            step="0.001"
                            min="0"
                            required
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <p v-if="form.errors.original_length_m" class="mt-1 text-sm text-red-600">
                            {{ form.errors.original_length_m }}
                        </p>
                    </div>
                    <div>
                        <label for="total_cost" class="block text-sm font-medium text-slate-700">
                            {{ $t("catalog.total_cost") }}
                        </label>
                        <input
                            id="total_cost"
                            v-model="form.total_cost"
                            type="number"
                            step="0.0001"
                            min="0"
                            required
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <p v-if="form.errors.total_cost" class="mt-1 text-sm text-red-600">
                            {{ form.errors.total_cost }}
                        </p>
                    </div>
                    <div>
                        <label for="supplier_id" class="block text-sm font-medium text-slate-700">
                            {{ $t("catalog.supplier_id") }}
                        </label>
                        <select
                            id="supplier_id"
                            v-model="form.supplier_id"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option value="">{{ $t("catalog.no_supplier") }}</option>
                            <option
                                v-for="supplier in props.suppliers"
                                :key="supplier.id"
                                :value="supplier.id"
                            >
                                {{ supplier.name }}
                            </option>
                        </select>
                    </div>
                    <div>
                        <label
                            for="receipt_reference"
                            class="block text-sm font-medium text-slate-700"
                        >
                            {{ $t("catalog.receipt_reference") }}
                        </label>
                        <input
                            id="receipt_reference"
                            v-model="form.receipt_reference"
                            type="text"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </div>
                    <div>
                        <label
                            for="warehouse_name"
                            class="block text-sm font-medium text-slate-700"
                        >
                            {{ $t("catalog.warehouse_name") }}
                        </label>
                        <input
                            id="warehouse_name"
                            v-model="form.warehouse_name"
                            type="text"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </div>
                </div>
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                >
                    {{ $t("app.actions.save") }}
                </button>
            </form>
        </div>
    </AppLayout>
</template>
