<script setup lang="ts">
import { onUnmounted, ref } from "vue";
import { trans } from "laravel-vue-i18n";
import { money } from "./salesFormat";
import type { LookupProduct } from "./salesTypes";

// Live product search (Phase B2) reusing the existing invoice
// product-lookup endpoint (sales.view permission, ?q= + optional
// warehouse_id). It only picks a product for a line; pricing and
// stock stay server-owned. The labelled product select beside it
// remains the fallback.
const props = defineProps<{
    businessId: number;
    warehouseId?: number | null;
}>();

const emit = defineEmits<{
    select: [product: LookupProduct];
}>();

const query = ref("");
const results = ref<LookupProduct[]>([]);
const searching = ref(false);
const searched = ref(false);
const error = ref<string | null>(null);
let timer: ReturnType<typeof setTimeout> | null = null;

async function run(): Promise<void> {
    const q = query.value.trim();
    if (q === "") {
        results.value = [];
        searched.value = false;
        return;
    }
    searching.value = true;
    error.value = null;
    try {
        const params = new URLSearchParams({ q });
        if (props.warehouseId !== null && props.warehouseId !== undefined) {
            params.set("warehouse_id", String(props.warehouseId));
        }
        const response = await fetch(
            `/businesses/${props.businessId}/sales/invoices/product-lookup?${params.toString()}`,
            { headers: { Accept: "application/json" } },
        );
        if (!response.ok) {
            throw new Error("lookup failed");
        }
        results.value = ((await response.json()) as { products: LookupProduct[] }).products;
        searched.value = true;
    } catch {
        results.value = [];
        error.value = trans("sales_pages.product_search_error");
    } finally {
        searching.value = false;
    }
}

function onInput(): void {
    if (timer !== null) {
        clearTimeout(timer);
    }
    timer = setTimeout(() => void run(), 250);
}

function pick(product: LookupProduct): void {
    emit("select", product);
    query.value = "";
    results.value = [];
    searched.value = false;
}

onUnmounted(() => {
    if (timer !== null) {
        clearTimeout(timer);
    }
});
</script>

<template>
    <div class="flex w-full flex-col gap-1 text-sm">
        <label class="flex flex-col gap-1">
            {{ $t("sales.product") }}
            <input
                v-model="query"
                type="text"
                :placeholder="$t('sales_pages.product_search')"
                class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                @input="onInput"
            />
        </label>
        <p v-if="searching" class="text-slate-500">{{ $t("sales_pages.searching") }}</p>
        <p v-else-if="error" class="text-red-700">{{ error }}</p>
        <p v-else-if="searched && results.length === 0" class="text-slate-500">
            {{ $t("sales_pages.no_product_results") }}
        </p>
        <ul v-if="results.length > 0" class="flex flex-col gap-1">
            <li v-for="product in results" :key="product.id">
                <button
                    type="button"
                    class="w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-start hover:bg-slate-100"
                    @click="pick(product)"
                >
                    {{ product.name_ar }} ({{ product.sku }})
                    <span v-if="product.unit_price !== null" class="text-slate-600">
                        · {{ $t("sales.unit_price") }}: {{ money(product.unit_price) }}
                    </span>
                    <span v-if="product.unit_name" class="text-slate-600">
                        · {{ product.unit_name }}
                    </span>
                    <span v-if="product.available_qty !== null" class="text-slate-600">
                        · {{ $t("sales.available_in_warehouse") }}: {{ product.available_qty }}
                    </span>
                </button>
            </li>
        </ul>
    </div>
</template>
