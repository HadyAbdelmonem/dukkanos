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
    products: { id: number; name_ar: string; sku: string }[];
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
                </label>
                <label class="block text-sm font-medium text-slate-700">
                    {{ $t("stock.product") }}
                    <select
                        v-model="form.lines[0].product_id"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option :value="0" disabled>{{ $t("stock.choose_product") }}</option>
                        <option
                            v-for="product in props.products"
                            :key="product.id"
                            :value="product.id"
                        >
                            {{ product.name_ar }} ({{ product.sku }})
                        </option>
                    </select>
                </label>
                <label class="block text-sm font-medium text-slate-700">
                    {{ $t("stock.quantity") }}
                    <input
                        v-model="form.lines[0].quantity"
                        type="text"
                        inputmode="decimal"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </label>
                <label class="flex items-center gap-2 text-sm font-medium text-slate-700">
                    <input v-model="form.in_transit" type="checkbox" />
                    {{ $t("stock.statuses.in_transit") }}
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
