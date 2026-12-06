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
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ $t("stock.reservation") }}</h1>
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
                </label>
                <label class="block text-sm font-medium text-slate-700">
                    {{ $t("stock.product") }}
                    <select
                        v-model="form.product_id"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option
                            v-for="product in props.products"
                            :key="product.id"
                            :value="product.id"
                        >
                            {{ product.name_ar }}
                        </option>
                    </select>
                </label>
                <label class="block text-sm font-medium text-slate-700">
                    {{ $t("stock.quantity") }}
                    <input
                        v-model="form.quantity"
                        type="text"
                        inputmode="decimal"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </label>
                <label class="block text-sm font-medium text-slate-700">
                    {{ $t("stock.expires_at") }}
                    <input
                        v-model="form.expires_at"
                        type="datetime-local"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </label>
                <label class="block text-sm font-medium text-slate-700">
                    {{ $t("app.notes") }}
                    <textarea
                        v-model="form.notes"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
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
