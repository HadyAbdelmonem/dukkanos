<script setup lang="ts">
import AppLayout from "../../../Layouts/AppLayout.vue";

// Supplier price comparison report
// (F7.6): one row per product with the
// last prices, the lowest in 12 months,
// the average cost, and the lowest
// verified quote beside the lowest
// invoice price.
const props = defineProps<{
    business: { id: number; name: string };
    rows: {
        product_id: number;
        product_name: string;
        sku: string;
        last_from_supplier: { cost: string; date: string } | null;
        last_from_any: { cost: string; date: string } | null;
        lowest_12m: string | null;
        average_cost: string | null;
        lowest_verified_quote: string | null;
    }[];
    products: { id: number; name_ar: string; sku: string }[];
    categories: { id: number; name_ar: string }[];
    filters: { product_id: string | null; category_id: string | null };
}>();
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-5xl flex-col gap-6">
            <div class="flex items-center justify-between">
                <h1 class="text-2xl font-bold">{{ $t("purchasing.price_comparison") }}</h1>
                <a
                    :href="`/businesses/${props.business.id}/purchasing/price-comparison/export`"
                    class="rounded border px-3 py-2"
                >
                    {{ $t("app.export") }}
                </a>
            </div>

            <form method="get" class="flex flex-wrap gap-4">
                <label class="flex flex-col gap-1">
                    <span>{{ $t("purchasing.product") }}</span>
                    <select name="product_id" class="rounded border p-2">
                        <option value="">{{ $t("purchasing.product") }}</option>
                        <option
                            v-for="product in props.products"
                            :key="product.id"
                            :value="product.id"
                            :selected="String(product.id) === String(props.filters.product_id)"
                        >
                            {{ product.name_ar }}
                        </option>
                    </select>
                </label>
                <label class="flex flex-col gap-1">
                    <span>{{ $t("catalog.category") }}</span>
                    <select name="category_id" class="rounded border p-2">
                        <option value="">{{ $t("catalog.category") }}</option>
                        <option
                            v-for="category in props.categories"
                            :key="category.id"
                            :value="category.id"
                            :selected="String(category.id) === String(props.filters.category_id)"
                        >
                            {{ category.name_ar }}
                        </option>
                    </select>
                </label>
                <button type="submit" class="self-end rounded bg-cyan-700 px-3 py-2 text-white">
                    {{ $t("app.filter") }}
                </button>
            </form>

            <table class="w-full border">
                <thead>
                    <tr class="bg-slate-100">
                        <th class="border p-2 text-start">{{ $t("purchasing.product") }}</th>
                        <th class="border p-2 text-start">{{ $t("purchasing.last_from_any") }}</th>
                        <th class="border p-2 text-start">{{ $t("purchasing.lowest_12m") }}</th>
                        <th class="border p-2 text-start">{{ $t("purchasing.average_cost") }}</th>
                        <th class="border p-2 text-start">
                            {{ $t("purchasing.lowest_verified_quote") }}
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="row in props.rows" :key="row.product_id">
                        <td class="border p-2">{{ row.product_name }} ({{ row.sku }})</td>
                        <td class="border p-2">{{ row.last_from_any?.cost ?? "—" }}</td>
                        <td class="border p-2">{{ row.lowest_12m ?? "—" }}</td>
                        <td class="border p-2">{{ row.average_cost ?? "—" }}</td>
                        <td class="border p-2">{{ row.lowest_verified_quote ?? "—" }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </AppLayout>
</template>
