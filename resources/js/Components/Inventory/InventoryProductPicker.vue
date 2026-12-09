<script setup lang="ts">
import { computed, onUnmounted, ref } from "vue";
import { trans } from "laravel-vue-i18n";
import { balanceFor, type InventoryLookupProduct } from "./inventoryTypes";

// Shared live product search picker for inventory forms (Batch C).
// Reuses GET catalog/product-lookup, extended with variants, the
// base unit and stock per warehouse (stock/cost only returned to
// stock managers). The parent owns product_id / variant_id in its
// form; this component owns the search box and the selected row,
// and shows the balance at the chosen warehouse when one is given.
const props = withDefaults(
    defineProps<{
        businessId: number;
        productId: number;
        variantId: number | null;
        warehouseId?: number | null;
        error?: string;
        variantError?: string;
        showStock?: boolean;
    }>(),
    { warehouseId: null, error: undefined, variantError: undefined, showStock: true },
);

const emit = defineEmits<{
    "update:productId": [id: number];
    "update:variantId": [id: number | null];
    select: [product: InventoryLookupProduct | null];
}>();

const query = ref("");
const results = ref<InventoryLookupProduct[]>([]);
const selected = ref<InventoryLookupProduct | null>(null);
const searching = ref(false);
const searched = ref(false);
const searchError = ref<string | null>(null);
let timer: ReturnType<typeof setTimeout> | null = null;

const balance = computed(() =>
    balanceFor(selected.value, props.warehouseId ?? null, props.variantId),
);

async function run(): Promise<void> {
    const q = query.value.trim();
    if (q === "") {
        results.value = [];
        searched.value = false;
        return;
    }
    searching.value = true;
    searchError.value = null;
    try {
        const response = await fetch(
            `/businesses/${props.businessId}/catalog/product-lookup?q=${encodeURIComponent(q)}`,
            { headers: { Accept: "application/json" } },
        );
        if (!response.ok) {
            throw new Error("lookup failed");
        }
        results.value = (
            (await response.json()) as { products: InventoryLookupProduct[] }
        ).products;
        searched.value = true;
    } catch {
        results.value = [];
        searchError.value = trans("stock.product_search_error");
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

function pick(product: InventoryLookupProduct): void {
    selected.value = product;
    emit("update:productId", product.id);
    emit("update:variantId", null);
    emit("select", product);
    query.value = "";
    results.value = [];
    searched.value = false;
}

function clear(): void {
    selected.value = null;
    emit("update:productId", 0);
    emit("update:variantId", null);
    emit("select", null);
}

function onVariant(event: Event): void {
    const value = (event.target as HTMLSelectElement).value;
    emit("update:variantId", value === "" ? null : Number(value));
}

onUnmounted(() => {
    if (timer !== null) {
        clearTimeout(timer);
    }
});
</script>

<template>
    <div class="flex w-full flex-col gap-2 text-sm">
        <label class="block font-medium text-slate-700">
            {{ $t("stock.product") }}
            <input
                v-model="query"
                type="text"
                :placeholder="$t('stock.product_search')"
                class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm font-normal"
                @input="onInput"
            />
        </label>
        <p v-if="props.error" class="text-sm text-red-600">{{ props.error }}</p>
        <p v-if="searching" class="text-slate-500">{{ $t("stock.searching") }}</p>
        <p v-else-if="searchError" class="text-red-700">{{ searchError }}</p>
        <p v-else-if="searched && results.length === 0" class="text-slate-500">
            {{ $t("stock.no_product_results") }}
        </p>
        <ul v-if="results.length > 0" class="flex flex-col gap-1">
            <li v-for="product in results" :key="product.id">
                <button
                    type="button"
                    class="w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-start hover:bg-slate-100"
                    @click="pick(product)"
                >
                    {{ product.name_ar }} ({{ product.sku }})
                    <span v-if="product.unit" class="text-slate-600">
                        · {{ $t("stock.unit") }}: {{ product.unit }}
                    </span>
                    <span v-if="product.variants.length > 0" class="text-slate-600">
                        · {{ $t("stock.variant") }}: {{ product.variants.length }}
                    </span>
                </button>
            </li>
        </ul>

        <div
            v-if="selected"
            class="flex flex-wrap items-center justify-between gap-2 rounded-lg bg-slate-50 px-3 py-2"
        >
            <span>
                {{ $t("stock.selected_product") }}:
                <span class="font-medium">{{ selected.name_ar }} ({{ selected.sku }})</span>
                <span v-if="selected.unit" class="text-slate-600">
                    · {{ $t("stock.unit") }}: {{ selected.unit }}
                </span>
            </span>
            <button
                type="button"
                class="rounded-lg border border-slate-300 px-2 py-1 text-xs font-medium text-slate-700 hover:bg-white"
                @click="clear"
            >
                {{ $t("stock.clear_product") }}
            </button>
        </div>

        <label
            v-if="selected && selected.variants.length > 0"
            class="block font-medium text-slate-700"
        >
            {{ $t("stock.variant") }}
            <select
                :value="props.variantId ?? ''"
                class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm font-normal"
                @change="onVariant"
            >
                <option value="">{{ $t("stock.no_variant") }}</option>
                <option v-for="variant in selected.variants" :key="variant.id" :value="variant.id">
                    {{ variant.name }} ({{ variant.sku }})
                </option>
            </select>
            <span v-if="props.variantError" class="mt-1 block text-sm font-normal text-red-600">
                {{ props.variantError }}
            </span>
        </label>

        <p v-if="selected && props.showStock !== false && props.warehouseId" class="text-slate-600">
            {{ $t("stock.current_balance") }}:
            <span class="font-medium">{{ balance?.on_hand ?? "0.000" }}</span>
            <span v-if="selected.unit"> {{ selected.unit }}</span>
            · {{ $t("stock.reserved") }}:
            <span class="font-medium">{{ balance?.reserved ?? "0.000" }}</span>
            · {{ $t("stock.available") }}:
            <span class="font-medium">{{ balance?.available ?? "0.000" }}</span>
            · {{ $t("stock.current_average_cost") }}:
            <span class="font-medium">{{ balance?.average_cost ?? "0.0000" }}</span>
        </p>
    </div>
</template>
