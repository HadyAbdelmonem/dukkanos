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
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-6">
            <div
                class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3"
            >
                <h1 class="text-2xl font-bold">{{ $t("purchasing.price_comparison") }}</h1>
                <a
                    :href="`/businesses/${props.business.id}/purchasing/price-comparison/export`"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                >
                    {{ $t("app.export") }}
                </a>
            </div>

            <form
                method="get"
                class="grid grid-cols-1 gap-4 rounded-xl border border-slate-200 bg-white px-4 py-4 sm:grid-cols-3"
            >
                <div>
                    <label class="block text-sm font-medium text-slate-700">
                        {{ $t("purchasing.product") }}
                    </label>
                    <select
                        name="product_id"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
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
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700">
                        {{ $t("catalog.category") }}
                    </label>
                    <select
                        name="category_id"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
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
                </div>
                <div class="flex items-end">
                    <button
                        type="submit"
                        class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                    >
                        {{ $t("app.filter") }}
                    </button>
                </div>
            </form>

            <div class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="bg-slate-50 text-start">
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("purchasing.product") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("purchasing.last_from_any") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("purchasing.lowest_12m") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("purchasing.average_cost") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("purchasing.lowest_verified_quote") }}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="row in props.rows"
                            :key="row.product_id"
                            class="border-t border-slate-200"
                        >
                            <td class="px-4 py-2">{{ row.product_name }} ({{ row.sku }})</td>
                            <td class="px-4 py-2">{{ row.last_from_any?.cost ?? "—" }}</td>
                            <td class="px-4 py-2">{{ row.lowest_12m ?? "—" }}</td>
                            <td class="px-4 py-2">{{ row.average_cost ?? "—" }}</td>
                            <td class="px-4 py-2">{{ row.lowest_verified_quote ?? "—" }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </AppLayout>
</template>
