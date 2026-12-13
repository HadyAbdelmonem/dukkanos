<script setup lang="ts">
import { money } from "../../../utils/format";
import { Link, router, useForm } from "@inertiajs/vue3";
import { computed, onUnmounted, ref } from "vue";
import AppLayout from "../../../Layouts/AppLayout.vue";
import ConfirmDialog from "../../../components/ui/ConfirmDialog.vue";
import EmptyState from "../../../components/ui/EmptyState.vue";

// Product detail (F3.1): variants, attributes, aliases and images
// are managed here. Images reuse the attachment upload; the first
// image is the main image. Units of measure (F3.2) are managed
// here too; the first unit assigned becomes the base unit.
interface VariantRow {
    id: number;
    name: string;
    sku: string;
    barcode: string | null;
    is_active: boolean;
}

interface AttributeRow {
    id: number;
    attribute_name: string;
    attribute_type: string;
    attribute_value: string;
    options: string[] | null;
}

interface AliasRow {
    id: number;
    alias: string;
}

interface ProductUnitRow {
    id: number;
    unit_id: number;
    unit_name: string;
    unit_symbol: string;
    unit_role: string;
    conversion_factor: string;
    barcode: string | null;
}

interface UnitOption {
    id: number;
    name_ar: string;
    symbol: string;
    precision: number;
}

interface PriceListOption {
    id: number;
    name: string;
}

interface PriceRow {
    id: number;
    variant_id: number | null;
    variant_name: string | null;
    unit_id: number;
    unit_name: string;
    price_list_id: number;
    price_list_name: string;
    price: string;
    minimum_price: string | null;
    target_margin_percent: string | null;
    min_quantity: string;
}

interface ImageRow {
    id: number;
    original_name: string;
    mime_type: string;
    size: number;
    created_at: string;
    url: string;
}

interface StockBalanceRow {
    warehouse_id: number;
    warehouse_name: string;
    variant_id: number | null;
    variant_name: string | null;
    on_hand: string;
    reserved: string;
    available: string;
}

interface SupplierCodeRow {
    id: number;
    supplier_id: number | null;
    supplier_code: string;
    supplier_name: string | null;
}

interface DuplicateCandidate {
    id: number;
    name_ar: string;
    sku: string;
    barcode: string | null;
    matched_on: string[];
}

interface RelationshipRow {
    id: number;
    type: string;
    related_product_id: number;
    related_product_name: string;
}

const props = defineProps<{
    business: { id: number; name: string };
    product: {
        id: number;
        name_ar: string;
        name_en: string | null;
        sku: string;
        barcode: string | null;
        product_type: string;
        status: string;
        minimum_stock: string;
        reorder_quantity: string;
        default_supplier_id: number | null;
        category: { id: number; name_ar: string } | null;
        brand: { id: number; name: string } | null;
        variants: VariantRow[];
        attributes: AttributeRow[];
        aliases: AliasRow[];
        product_units: ProductUnitRow[];
    };
    images: ImageRow[];
    units: UnitOption[];
    price_lists: PriceListOption[];
    prices: PriceRow[];
    suggested_prices: Record<string, string>;
    supplier_codes: SupplierCodeRow[];
    duplicate_candidates: DuplicateCandidate[];
    relationships: RelationshipRow[];
    relationshipTypes: string[];
    suppliers: { id: number; name: string }[];
    stock_balances: StockBalanceRow[];
    canUpdate: boolean;
    canArchive: boolean;
    canManagePrices: boolean;
    canViewPriceHistory: boolean;
    canUploadImages: boolean;
    canDeleteImages: boolean;
    canManageSupplierPrices: boolean;
    canViewStock: boolean;
    supplier_prices: {
        summary: {
            last_from_supplier: {
                cost: string;
                date: string;
                currency: string;
                document_number: string;
            } | null;
            last_from_any: {
                cost: string;
                date: string;
                currency: string;
                document_number: string;
            } | null;
            lowest_12m: string | null;
            average_cost: string | null;
            threshold: string;
        };
        history: {
            cost: string;
            date: string;
            currency: string;
            supplier_id: number;
            supplier_name: string;
            document_number: string;
            base_quantity: string;
            invoice_id: number;
        }[];
        quotes: {
            id: number;
            supplier_id: number;
            supplier_name: string;
            price: string;
            currency: string;
            verified: boolean;
            valid_from: string | null;
            valid_until: string | null;
        }[];
        sparkline: { date: string; cost: string }[];
        substitutes: { id: number; name_ar: string; type: string }[];
    };
}>();

const base = `/businesses/${props.business.id}/products/${props.product.id}`;

const variantForm = useForm({ name: "", sku: "", barcode: "" });
const attributeForm = useForm({
    attribute_name: "",
    attribute_type: "text",
    attribute_value: "",
    options: "",
});
const aliasForm = useForm({ alias: "" });
const priceForm = useForm({
    variant_id: "",
    unit_id: "",
    price_list_id: "",
    price: "",
    minimum_price: "",
    target_margin_percent: "",
    min_quantity: "1",
    reason: "",
});
const unitForm = useForm({
    unit_id: "",
    unit_role: "selling",
    conversion_factor: "1",
    barcode: "",
});
const uploadForm = useForm<{ file: File | null }>({ file: null });
const supplierCodeForm = useForm({
    supplier_id: "",
    supplier_code: "",
    supplier_name: "",
});
const relationshipForm = useForm({
    related_product_id: "" as string | number,
    type: "substitute",
});

// Variant edit (PATCH route): one inline form at a time.
const editingVariantId = ref<number | null>(null);
const variantEditForm = useForm({
    name: "",
    sku: "",
    barcode: "",
    is_active: true,
});

function startEditVariant(variant: VariantRow): void {
    editingVariantId.value = variant.id;
    variantEditForm.name = variant.name;
    variantEditForm.sku = variant.sku;
    variantEditForm.barcode = variant.barcode ?? "";
    variantEditForm.is_active = variant.is_active;
    variantEditForm.clearErrors();
}

function submitVariantEdit(): void {
    if (editingVariantId.value === null) {
        return;
    }
    variantEditForm
        .transform((data) => ({
            ...data,
            barcode: data.barcode.trim() === "" ? null : data.barcode.trim(),
        }))
        .patch(`${base}/variants/${editingVariantId.value}`, {
            preserveScroll: true,
            onSuccess: () => {
                editingVariantId.value = null;
            },
        });
}

function toggleVariantActive(variant: VariantRow): void {
    router.patch(
        `${base}/variants/${variant.id}`,
        { is_active: !variant.is_active },
        { preserveScroll: true },
    );
}

function supplierName(supplierId: number | null): string {
    if (supplierId === null) {
        return "—";
    }
    return props.suppliers.find((supplier) => supplier.id === supplierId)?.name ?? "—";
}

// Related-product live search (catalog product-lookup):
// type a name/SKU/barcode, pick from the results — no raw ids.
interface RelatedCandidate {
    id: number;
    name_ar: string;
    sku: string;
    barcode: string | null;
}
const relatedQuery = ref("");
const relatedResults = ref<RelatedCandidate[]>([]);
const relatedSearching = ref(false);
const relatedSearched = ref(false);
let relatedTimer: ReturnType<typeof setTimeout> | null = null;

async function runRelatedSearch(): Promise<void> {
    const q = relatedQuery.value.trim();
    if (q === "") {
        relatedResults.value = [];
        relatedSearched.value = false;
        return;
    }
    relatedSearching.value = true;
    try {
        const response = await fetch(
            `/businesses/${props.business.id}/catalog/product-lookup?q=${encodeURIComponent(q)}&exclude_id=${props.product.id}`,
            { headers: { Accept: "application/json" } },
        );
        if (!response.ok) {
            throw new Error("lookup failed");
        }
        relatedResults.value = (
            (await response.json()) as { products: RelatedCandidate[] }
        ).products;
        relatedSearched.value = true;
    } catch {
        relatedResults.value = [];
        relatedSearched.value = true;
    } finally {
        relatedSearching.value = false;
    }
}

function onRelatedInput(): void {
    relationshipForm.related_product_id = "";
    if (relatedTimer !== null) {
        clearTimeout(relatedTimer);
    }
    relatedTimer = setTimeout(() => void runRelatedSearch(), 250);
}

function pickRelated(candidate: RelatedCandidate): void {
    relationshipForm.related_product_id = candidate.id;
    relatedQuery.value = `${candidate.name_ar} (${candidate.sku})`;
    relatedResults.value = [];
    relatedSearched.value = false;
}

onUnmounted(() => {
    if (relatedTimer !== null) {
        clearTimeout(relatedTimer);
    }
});
const quoteForm = useForm({
    supplier_id: "",
    price: "",
    currency: "EGP",
    verified: false,
    valid_from: "",
    valid_until: "",
});

const deleteImageId = ref<number | null>(null);
const deleteAttributeId = ref<number | null>(null);
const deleteAliasId = ref<number | null>(null);
const deleteUnitId = ref<number | null>(null);
const deletePriceId = ref<number | null>(null);
const deleteSupplierCodeId = ref<number | null>(null);
const mergeDuplicateId = ref<number | null>(null);

function submitVariant(): void {
    variantForm.post(`${base}/variants`, {
        preserveScroll: true,
        onSuccess: () => variantForm.reset(),
    });
}

function submitAttribute(): void {
    attributeForm
        .transform((data) => ({
            ...data,
            options:
                data.attribute_type === "select" && data.options.trim() !== ""
                    ? data.options
                          .split("\n")
                          .map((line) => line.trim())
                          .filter((line) => line !== "")
                    : null,
        }))
        .post(`${base}/attributes`, {
            preserveScroll: true,
            onSuccess: () => attributeForm.reset(),
        });
}

function submitAlias(): void {
    aliasForm.post(`${base}/aliases`, {
        preserveScroll: true,
        onSuccess: () => aliasForm.reset(),
    });
}

function submitPrice(): void {
    priceForm
        .transform((data) => ({
            ...data,
            variant_id: data.variant_id === "" ? null : Number(data.variant_id),
            unit_id: Number(data.unit_id),
            price_list_id: Number(data.price_list_id),
            minimum_price: data.minimum_price.trim() === "" ? null : data.minimum_price.trim(),
            target_margin_percent:
                data.target_margin_percent.trim() === "" ? null : data.target_margin_percent.trim(),
            reason: data.reason.trim() === "" ? null : data.reason.trim(),
        }))
        .post(`${base}/prices`, {
            preserveScroll: true,
            onSuccess: () => priceForm.reset(),
        });
}

function confirmDeletePrice(): void {
    if (deletePriceId.value === null) {
        return;
    }
    router.delete(`${base}/prices/${deletePriceId.value}`, {
        preserveScroll: true,
    });
    deletePriceId.value = null;
}

function submitSupplierCode(): void {
    supplierCodeForm
        .transform((data) => ({
            ...data,
            supplier_id: data.supplier_id === "" ? null : Number(data.supplier_id),
            supplier_name: data.supplier_name.trim() === "" ? null : data.supplier_name.trim(),
        }))
        .post(`${base}/supplier-codes`, {
            preserveScroll: true,
            onSuccess: () => supplierCodeForm.reset(),
        });
}

function submitQuote(): void {
    quoteForm
        .transform((data) => ({
            ...data,
            supplier_id: Number(data.supplier_id),
            valid_from: data.valid_from.trim() === "" ? null : data.valid_from.trim(),
            valid_until: data.valid_until.trim() === "" ? null : data.valid_until.trim(),
        }))
        .post(`${base}/supplier-prices`, {
            preserveScroll: true,
            onSuccess: () => quoteForm.reset(),
        });
}

// The sparkline (F7.6): an inline SVG
// polyline of the cost over time — no
// chart library. Points are the posted
// invoice costs in the base currency,
// oldest first.
const sparklinePoints = computed(() => {
    const points = props.supplier_prices.sparkline;
    if (points.length === 0) {
        return "";
    }
    const costs = points.map((point) => Number(point.cost));
    const min = Math.min(...costs);
    const max = Math.max(...costs);
    const span = max - min || 1;
    return points
        .map((point, index) => {
            const x = points.length === 1 ? 50 : (index / (points.length - 1)) * 100;
            const y = 38 - ((Number(point.cost) - min) / span) * 36;
            return `${x.toFixed(1)},${y.toFixed(1)}`;
        })
        .join(" ");
});

function submitRelationship(): void {
    relationshipForm
        .transform((data) => ({
            ...data,
            related_product_id: Number(data.related_product_id),
        }))
        .post(`${base}/relationships`, {
            preserveScroll: true,
            onSuccess: () => {
                relationshipForm.reset();
                relatedQuery.value = "";
            },
        });
}

function confirmDeleteSupplierCode(): void {
    if (deleteSupplierCodeId.value === null) {
        return;
    }
    router.delete(`${base}/supplier-codes/${deleteSupplierCodeId.value}`, {
        preserveScroll: true,
    });
    deleteSupplierCodeId.value = null;
}

function confirmMerge(): void {
    if (mergeDuplicateId.value === null) {
        return;
    }
    router.post(
        `${base}/merge/${mergeDuplicateId.value}`,
        { confirmed: true },
        { preserveScroll: true },
    );
    mergeDuplicateId.value = null;
}

function submitUnit(): void {
    unitForm
        .transform((data) => ({
            ...data,
            unit_id: Number(data.unit_id),
            barcode: data.barcode.trim() === "" ? null : data.barcode.trim(),
        }))
        .post(`${base}/units`, {
            preserveScroll: true,
            onSuccess: () => unitForm.reset(),
        });
}

function setBaseUnit(productUnitId: number): void {
    router.post(`${base}/units/${productUnitId}/set-base`, {}, { preserveScroll: true });
}

function confirmDeleteUnit(): void {
    if (deleteUnitId.value === null) {
        return;
    }
    router.delete(`${base}/units/${deleteUnitId.value}`, {
        preserveScroll: true,
    });
    deleteUnitId.value = null;
}

function submitImage(): void {
    uploadForm.post(`${base}/attachments`, {
        preserveScroll: true,
        onSuccess: () => uploadForm.reset(),
    });
}

function confirmDeleteImage(): void {
    if (deleteImageId.value === null) {
        return;
    }
    router.delete(`${base}/attachments/${deleteImageId.value}`, {
        preserveScroll: true,
    });
    deleteImageId.value = null;
}

function confirmDeleteAttribute(): void {
    if (deleteAttributeId.value === null) {
        return;
    }
    router.delete(`${base}/attributes/${deleteAttributeId.value}`, {
        preserveScroll: true,
    });
    deleteAttributeId.value = null;
}

function confirmDeleteAlias(): void {
    if (deleteAliasId.value === null) {
        return;
    }
    router.delete(`${base}/aliases/${deleteAliasId.value}`, {
        preserveScroll: true,
    });
    deleteAliasId.value = null;
}
</script>

<template>
    <AppLayout :title="product.name_ar">
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h1 class="text-2xl font-bold">{{ product.name_ar }}</h1>
                        <p v-if="product.name_en" class="mt-1 text-sm text-slate-500">
                            {{ product.name_en }}
                        </p>
                    </div>
                    <div class="flex items-center gap-2">
                        <span
                            v-if="product.status === 'active'"
                            class="rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-medium text-emerald-800"
                        >
                            {{ $t("catalog.active") }}
                        </span>
                        <span
                            v-else
                            class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700"
                        >
                            {{ $t("catalog.archived") }}
                        </span>
                        <a
                            v-if="canViewStock"
                            :href="`/businesses/${business.id}/inventory/item-card/${product.id}`"
                            class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                        >
                            {{ $t("catalog.item_card") }}
                        </a>
                        <a
                            v-if="canUpdate"
                            :href="`${base}/edit`"
                            class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                        >
                            {{ $t("app.edit") }}
                        </a>
                    </div>
                </div>
                <dl
                    class="mt-4 grid grid-cols-[140px_1fr] gap-x-4 gap-y-2 border-t border-slate-200 pt-4 text-sm"
                >
                    <dt class="text-slate-500">{{ $t("catalog.sku") }}</dt>
                    <dd class="font-medium text-slate-900">{{ product.sku }}</dd>
                    <dt class="text-slate-500">{{ $t("catalog.barcode") }}</dt>
                    <dd class="font-medium text-slate-900">{{ product.barcode ?? "—" }}</dd>
                    <dt class="text-slate-500">{{ $t("catalog.category") }}</dt>
                    <dd class="font-medium text-slate-900">
                        {{ product.category?.name_ar ?? "—" }}
                    </dd>
                    <dt class="text-slate-500">{{ $t("catalog.brand") }}</dt>
                    <dd class="font-medium text-slate-900">{{ product.brand?.name ?? "—" }}</dd>
                    <dt class="text-slate-500">{{ $t("catalog.product_type") }}</dt>
                    <dd class="font-medium text-slate-900">
                        <span
                            class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700"
                        >
                            {{ $t(`catalog.type_${product.product_type}`) }}
                        </span>
                    </dd>
                    <dt class="text-slate-500">{{ $t("catalog.minimum_stock") }}</dt>
                    <dd class="font-medium text-slate-900">{{ product.minimum_stock }}</dd>
                    <dt class="text-slate-500">{{ $t("catalog.reorder_quantity") }}</dt>
                    <dd class="font-medium text-slate-900">{{ product.reorder_quantity }}</dd>
                </dl>
            </div>

            <section
                v-if="canViewStock"
                class="rounded-xl border border-slate-200 bg-white px-4 py-4"
            >
                <h2 class="text-base font-semibold">{{ $t("stock.balances") }}</h2>
                <EmptyState v-if="stock_balances.length === 0" :title="$t('stock.balances')" />
                <div v-else class="mt-3 overflow-x-auto rounded-xl border border-slate-200">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="bg-slate-50 text-start">
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("stock.warehouse") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("stock.on_hand") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("stock.reserved") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("stock.available") }}
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="row in stock_balances"
                                :key="`${row.warehouse_id}-${row.variant_id ?? 0}`"
                                class="border-t border-slate-200"
                            >
                                <td class="px-4 py-2 font-medium">
                                    {{ row.warehouse_name }}
                                    <span v-if="row.variant_name"> ({{ row.variant_name }}) </span>
                                </td>
                                <td class="px-4 py-2">{{ row.on_hand }}</td>
                                <td class="px-4 py-2">{{ row.reserved }}</td>
                                <td class="px-4 py-2 font-medium">{{ row.available }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <section class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <h2 class="text-base font-semibold">{{ $t("catalog.variants") }}</h2>
                <EmptyState
                    v-if="product.variants.length === 0"
                    :title="$t('catalog.no_variants')"
                />
                <ul v-else class="mt-3 flex flex-col gap-2 text-sm">
                    <li
                        v-for="variant in product.variants"
                        :key="variant.id"
                        class="flex flex-col gap-2 rounded-lg bg-slate-50 px-3 py-2"
                    >
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="font-medium">
                                {{ variant.name }} — {{ variant.sku }}
                                <span
                                    v-if="variant.is_active"
                                    class="rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-medium text-emerald-800"
                                >
                                    {{ $t("catalog.variant_active") }}
                                </span>
                                <span
                                    v-else
                                    class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700"
                                >
                                    {{ $t("catalog.archived") }}
                                </span>
                            </span>
                            <span v-if="canUpdate" class="flex gap-2">
                                <button
                                    type="button"
                                    class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                                    @click="startEditVariant(variant)"
                                >
                                    {{ $t("catalog.edit_variant") }}
                                </button>
                                <button
                                    type="button"
                                    class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                                    @click="toggleVariantActive(variant)"
                                >
                                    {{
                                        variant.is_active
                                            ? $t("catalog.deactivate_variant")
                                            : $t("catalog.activate_variant")
                                    }}
                                </button>
                            </span>
                        </div>
                        <form
                            v-if="canUpdate && editingVariantId === variant.id"
                            class="flex flex-col gap-3 border-t border-slate-200 pt-3"
                            novalidate
                            @submit.prevent="submitVariantEdit"
                        >
                            <label class="block text-sm font-medium text-slate-700">
                                {{ $t("catalog.name") }}
                                <input
                                    v-model="variantEditForm.name"
                                    type="text"
                                    required
                                    class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                />
                            </label>
                            <label class="block text-sm font-medium text-slate-700">
                                {{ $t("catalog.sku") }}
                                <input
                                    v-model="variantEditForm.sku"
                                    type="text"
                                    required
                                    class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                />
                            </label>
                            <label class="block text-sm font-medium text-slate-700">
                                {{ $t("catalog.barcode") }}
                                <input
                                    v-model="variantEditForm.barcode"
                                    type="text"
                                    class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                />
                            </label>
                            <label
                                class="flex items-center gap-2 text-sm font-medium text-slate-700"
                            >
                                <input v-model="variantEditForm.is_active" type="checkbox" />
                                {{ $t("catalog.variant_active") }}
                            </label>
                            <div v-if="variantEditForm.errors.sku" class="text-sm text-red-600">
                                {{ variantEditForm.errors.sku }}
                            </div>
                            <div v-if="variantEditForm.errors.barcode" class="text-sm text-red-600">
                                {{ variantEditForm.errors.barcode }}
                            </div>
                            <div class="flex gap-2">
                                <button
                                    type="submit"
                                    :disabled="variantEditForm.processing"
                                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                                >
                                    {{ $t("app.save") }}
                                </button>
                                <button
                                    type="button"
                                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                                    @click="editingVariantId = null"
                                >
                                    {{ $t("app.actions.cancel") }}
                                </button>
                            </div>
                        </form>
                    </li>
                </ul>
                <form
                    v-if="canUpdate && product.product_type === 'variant'"
                    class="mt-4 flex flex-col gap-4 border-t border-slate-200 pt-4"
                    novalidate
                    @submit.prevent="submitVariant"
                >
                    <label class="block text-sm font-medium text-slate-700">
                        {{ $t("catalog.name") }}
                        <input
                            v-model="variantForm.name"
                            type="text"
                            required
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </label>
                    <label class="block text-sm font-medium text-slate-700">
                        {{ $t("catalog.sku") }}
                        <input
                            v-model="variantForm.sku"
                            type="text"
                            required
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </label>
                    <label class="block text-sm font-medium text-slate-700">
                        {{ $t("catalog.barcode") }}
                        <input
                            v-model="variantForm.barcode"
                            type="text"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </label>
                    <div v-if="variantForm.errors.sku" class="mt-1 text-sm text-red-600">
                        {{ variantForm.errors.sku }}
                    </div>
                    <div v-if="variantForm.errors.barcode" class="mt-1 text-sm text-red-600">
                        {{ variantForm.errors.barcode }}
                    </div>
                    <button
                        type="submit"
                        :disabled="variantForm.processing"
                        class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                    >
                        {{ $t("catalog.add_variant") }}
                    </button>
                </form>
            </section>

            <section class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <h2 class="text-base font-semibold">{{ $t("catalog.attributes") }}</h2>
                <EmptyState
                    v-if="product.attributes.length === 0"
                    :title="$t('catalog.no_attributes')"
                />
                <ul v-else class="mt-3 flex flex-col gap-2 text-sm">
                    <li
                        v-for="attribute in product.attributes"
                        :key="attribute.id"
                        class="flex flex-wrap items-center justify-between gap-2 rounded-lg bg-slate-50 px-3 py-2"
                    >
                        <span class="font-medium">
                            {{ attribute.attribute_name }}
                            <span
                                class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700"
                            >
                                {{ $t(`catalog.attribute_type_${attribute.attribute_type}`) }}
                            </span>
                            : {{ attribute.attribute_value }}
                        </span>
                        <button
                            v-if="canUpdate"
                            type="button"
                            class="rounded-lg border border-red-300 px-3 py-1.5 text-sm font-medium text-red-700 hover:bg-red-50"
                            @click="deleteAttributeId = attribute.id"
                        >
                            {{ $t("app.delete") }}
                        </button>
                    </li>
                </ul>
                <form
                    v-if="canUpdate"
                    class="mt-4 flex flex-col gap-4 border-t border-slate-200 pt-4"
                    novalidate
                    @submit.prevent="submitAttribute"
                >
                    <label class="block text-sm font-medium text-slate-700">
                        {{ $t("catalog.attribute_name") }}
                        <input
                            v-model="attributeForm.attribute_name"
                            type="text"
                            required
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </label>
                    <label class="block text-sm font-medium text-slate-700">
                        {{ $t("catalog.attribute_type") }}
                        <select
                            v-model="attributeForm.attribute_type"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option value="text">{{ $t("catalog.attribute_type_text") }}</option>
                            <option value="number">
                                {{ $t("catalog.attribute_type_number") }}
                            </option>
                            <option value="boolean">
                                {{ $t("catalog.attribute_type_boolean") }}
                            </option>
                            <option value="select">
                                {{ $t("catalog.attribute_type_select") }}
                            </option>
                            <option value="date">{{ $t("catalog.attribute_type_date") }}</option>
                        </select>
                    </label>
                    <label class="block text-sm font-medium text-slate-700">
                        {{ $t("catalog.attribute_value") }}
                        <input
                            v-model="attributeForm.attribute_value"
                            type="text"
                            required
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </label>
                    <label
                        v-if="attributeForm.attribute_type === 'select'"
                        class="block text-sm font-medium text-slate-700"
                    >
                        {{ $t("catalog.attribute_options") }}
                        <textarea
                            v-model="attributeForm.options"
                            rows="3"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        ></textarea>
                    </label>
                    <div
                        v-if="attributeForm.errors.attribute_value"
                        class="mt-1 text-sm text-red-600"
                    >
                        {{ attributeForm.errors.attribute_value }}
                    </div>
                    <div v-if="attributeForm.errors.options" class="mt-1 text-sm text-red-600">
                        {{ attributeForm.errors.options }}
                    </div>
                    <button
                        type="submit"
                        :disabled="attributeForm.processing"
                        class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                    >
                        {{ $t("catalog.add_attribute") }}
                    </button>
                </form>
            </section>

            <section class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <h2 class="text-base font-semibold">{{ $t("catalog.aliases") }}</h2>
                <EmptyState v-if="product.aliases.length === 0" :title="$t('catalog.no_aliases')" />
                <ul v-else class="mt-3 flex flex-col gap-2 text-sm">
                    <li
                        v-for="alias in product.aliases"
                        :key="alias.id"
                        class="flex flex-wrap items-center justify-between gap-2 rounded-lg bg-slate-50 px-3 py-2"
                    >
                        <span class="font-medium">{{ alias.alias }}</span>
                        <button
                            v-if="canUpdate"
                            type="button"
                            class="rounded-lg border border-red-300 px-3 py-1.5 text-sm font-medium text-red-700 hover:bg-red-50"
                            @click="deleteAliasId = alias.id"
                        >
                            {{ $t("app.delete") }}
                        </button>
                    </li>
                </ul>
                <form
                    v-if="canUpdate"
                    class="mt-4 flex flex-col gap-4 border-t border-slate-200 pt-4"
                    novalidate
                    @submit.prevent="submitAlias"
                >
                    <label class="block text-sm font-medium text-slate-700">
                        {{ $t("catalog.alias") }}
                        <input
                            v-model="aliasForm.alias"
                            type="text"
                            required
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </label>
                    <div v-if="aliasForm.errors.alias" class="mt-1 text-sm text-red-600">
                        {{ aliasForm.errors.alias }}
                    </div>
                    <button
                        type="submit"
                        :disabled="aliasForm.processing"
                        class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                    >
                        {{ $t("catalog.add_alias") }}
                    </button>
                </form>
            </section>

            <section class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <h2 class="text-base font-semibold">{{ $t("units.title") }}</h2>
                <EmptyState
                    v-if="product.product_units.length === 0"
                    :title="$t('units.empty_product_units')"
                />
                <ul v-else class="mt-3 flex flex-col gap-2 text-sm">
                    <li
                        v-for="row in product.product_units"
                        :key="row.id"
                        class="flex flex-wrap items-center justify-between gap-2 rounded-lg bg-slate-50 px-3 py-2"
                    >
                        <span class="font-medium">
                            {{ row.unit_name }} ({{ row.unit_symbol }})
                            <span
                                class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700"
                            >
                                {{ $t(`units.role_${row.unit_role}`) }}
                            </span>
                            × {{ row.conversion_factor }}
                        </span>
                        <span v-if="canUpdate" class="flex gap-2">
                            <button
                                v-if="row.unit_role !== 'base'"
                                type="button"
                                class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                                @click="setBaseUnit(row.id)"
                            >
                                {{ $t("units.set_base") }}
                            </button>
                            <button
                                v-if="row.unit_role !== 'base'"
                                type="button"
                                class="rounded-lg border border-red-300 px-3 py-1.5 text-sm font-medium text-red-700 hover:bg-red-50"
                                @click="deleteUnitId = row.id"
                            >
                                {{ $t("units.remove") }}
                            </button>
                        </span>
                    </li>
                </ul>
                <form
                    v-if="canUpdate"
                    class="mt-4 flex flex-col gap-4 border-t border-slate-200 pt-4"
                    novalidate
                    @submit.prevent="submitUnit"
                >
                    <label class="block text-sm font-medium text-slate-700">
                        {{ $t("units.assign_unit") }}
                        <select
                            v-model="unitForm.unit_id"
                            required
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option value="" disabled>—</option>
                            <option v-for="unit in units" :key="unit.id" :value="unit.id">
                                {{ unit.name_ar }} ({{ unit.symbol }})
                            </option>
                        </select>
                    </label>
                    <label class="block text-sm font-medium text-slate-700">
                        {{ $t("units.unit_role") }}
                        <select
                            v-model="unitForm.unit_role"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option value="selling">{{ $t("units.role_selling") }}</option>
                            <option value="purchasing">{{ $t("units.role_purchasing") }}</option>
                            <option value="base">{{ $t("units.role_base") }}</option>
                        </select>
                    </label>
                    <label class="block text-sm font-medium text-slate-700">
                        {{ $t("units.conversion_factor") }}
                        <input
                            v-model="unitForm.conversion_factor"
                            type="text"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </label>
                    <p class="text-sm text-slate-500">{{ $t("units.factor_help") }}</p>
                    <label class="block text-sm font-medium text-slate-700">
                        {{ $t("units.barcode") }}
                        <input
                            v-model="unitForm.barcode"
                            type="text"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </label>
                    <div v-if="unitForm.errors.unit_id" class="mt-1 text-sm text-red-600">
                        {{ unitForm.errors.unit_id }}
                    </div>
                    <div v-if="unitForm.errors.conversion_factor" class="mt-1 text-sm text-red-600">
                        {{ unitForm.errors.conversion_factor }}
                    </div>
                    <div v-if="unitForm.errors.barcode" class="mt-1 text-sm text-red-600">
                        {{ unitForm.errors.barcode }}
                    </div>
                    <button
                        type="submit"
                        :disabled="unitForm.processing"
                        class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                    >
                        {{ $t("units.assign_unit") }}
                    </button>
                </form>
            </section>

            <section class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="text-base font-semibold">{{ $t("pricing.prices") }}</h2>
                    <a
                        v-if="canViewPriceHistory"
                        :href="`${base}/price-history`"
                        class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    >
                        {{ $t("pricing.history") }}
                    </a>
                </div>
                <EmptyState v-if="prices.length === 0" :title="$t('pricing.prices')" />
                <ul v-else class="mt-3 flex flex-col gap-2 text-sm">
                    <li
                        v-for="row in prices"
                        :key="row.id"
                        class="flex flex-wrap items-center justify-between gap-2 rounded-lg bg-slate-50 px-3 py-2"
                    >
                        <span class="font-medium">
                            {{ row.unit_name }} / {{ row.price_list_name }} — {{ row.price }}
                            <span v-if="row.variant_name"> ({{ row.variant_name }}) </span>
                            <span v-if="Number(row.min_quantity) > 1">
                                × {{ row.min_quantity }}+
                            </span>
                        </span>
                        <button
                            v-if="canManagePrices"
                            type="button"
                            class="rounded-lg border border-red-300 px-3 py-1.5 text-sm font-medium text-red-700 hover:bg-red-50"
                            @click="deletePriceId = row.id"
                        >
                            {{ $t("pricing.remove") }}
                        </button>
                    </li>
                </ul>
                <form
                    v-if="canManagePrices"
                    class="mt-4 flex flex-col gap-4 border-t border-slate-200 pt-4"
                    novalidate
                    @submit.prevent="submitPrice"
                >
                    <label
                        v-if="product.variants.length > 0"
                        class="block text-sm font-medium text-slate-700"
                    >
                        {{ $t("catalog.price_variant") }}
                        <select
                            v-model="priceForm.variant_id"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option value="">{{ $t("catalog.price_all_variants") }}</option>
                            <option
                                v-for="variant in product.variants"
                                :key="variant.id"
                                :value="variant.id"
                            >
                                {{ variant.name }} — {{ variant.sku }}
                            </option>
                        </select>
                    </label>
                    <label class="block text-sm font-medium text-slate-700">
                        {{ $t("units.assign_unit") }}
                        <select
                            v-model="priceForm.unit_id"
                            required
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option value="" disabled>—</option>
                            <option
                                v-for="assignment in product.product_units"
                                :key="assignment.id"
                                :value="assignment.unit_id"
                            >
                                {{ assignment.unit_name }} ({{ assignment.unit_symbol }})
                            </option>
                        </select>
                    </label>
                    <label class="block text-sm font-medium text-slate-700">
                        {{ $t("pricing.title") }}
                        <select
                            v-model="priceForm.price_list_id"
                            required
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option value="" disabled>—</option>
                            <option v-for="list in price_lists" :key="list.id" :value="list.id">
                                {{ list.name }}
                            </option>
                        </select>
                    </label>
                    <label class="block text-sm font-medium text-slate-700">
                        {{ $t("pricing.price") }}
                        <input
                            v-model="priceForm.price"
                            type="text"
                            required
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </label>
                    <p
                        v-if="
                            priceForm.unit_id !== '' &&
                            priceForm.price_list_id !== '' &&
                            suggested_prices[`${priceForm.unit_id}:${priceForm.price_list_id}`]
                        "
                        class="text-sm text-slate-500"
                    >
                        {{ $t("pricing.suggested_price") }}:
                        {{ suggested_prices[`${priceForm.unit_id}:${priceForm.price_list_id}`] }}
                    </p>
                    <label class="block text-sm font-medium text-slate-700">
                        {{ $t("pricing.minimum_price") }}
                        <input
                            v-model="priceForm.minimum_price"
                            type="text"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </label>
                    <label class="block text-sm font-medium text-slate-700">
                        {{ $t("pricing.target_margin_percent") }}
                        <input
                            v-model="priceForm.target_margin_percent"
                            type="text"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </label>
                    <label class="block text-sm font-medium text-slate-700">
                        {{ $t("pricing.min_quantity") }}
                        <input
                            v-model="priceForm.min_quantity"
                            type="text"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </label>
                    <label class="block text-sm font-medium text-slate-700">
                        {{ $t("pricing.reason") }}
                        <input
                            v-model="priceForm.reason"
                            type="text"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </label>
                    <div v-if="priceForm.errors.price" class="mt-1 text-sm text-red-600">
                        {{ priceForm.errors.price }}
                    </div>
                    <div v-if="priceForm.errors.minimum_price" class="mt-1 text-sm text-red-600">
                        {{ priceForm.errors.minimum_price }}
                    </div>
                    <button
                        type="submit"
                        :disabled="priceForm.processing"
                        class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                    >
                        {{ $t("pricing.set_price") }}
                    </button>
                </form>
            </section>

            <section class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <h2 class="text-base font-semibold">{{ $t("catalog.supplier_codes") }}</h2>
                <EmptyState
                    v-if="supplier_codes.length === 0"
                    :title="$t('catalog.supplier_codes')"
                />
                <ul v-else class="mt-3 flex flex-col gap-2 text-sm">
                    <li
                        v-for="row in supplier_codes"
                        :key="row.id"
                        class="flex flex-wrap items-center justify-between gap-2 rounded-lg bg-slate-50 px-3 py-2"
                    >
                        <span class="font-medium">
                            {{ supplierName(row.supplier_id) }}
                            — {{ row.supplier_code }}
                            <span v-if="row.supplier_name"> ({{ row.supplier_name }}) </span>
                        </span>
                        <button
                            v-if="canUpdate"
                            type="button"
                            class="rounded-lg border border-red-300 px-3 py-1.5 text-sm font-medium text-red-700 hover:bg-red-50"
                            @click="deleteSupplierCodeId = row.id"
                        >
                            {{ $t("app.delete") }}
                        </button>
                    </li>
                </ul>
                <form
                    v-if="canUpdate"
                    class="mt-4 flex flex-col gap-4 border-t border-slate-200 pt-4"
                    novalidate
                    @submit.prevent="submitSupplierCode"
                >
                    <label class="block text-sm font-medium text-slate-700">
                        {{ $t("catalog.supplier_id") }}
                        <select
                            v-model="supplierCodeForm.supplier_id"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option value="">—</option>
                            <option
                                v-for="supplier in suppliers"
                                :key="supplier.id"
                                :value="supplier.id"
                            >
                                {{ supplier.name }}
                            </option>
                        </select>
                    </label>
                    <label class="block text-sm font-medium text-slate-700">
                        {{ $t("catalog.supplier_code") }}
                        <input
                            v-model="supplierCodeForm.supplier_code"
                            type="text"
                            required
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </label>
                    <label class="block text-sm font-medium text-slate-700">
                        {{ $t("catalog.supplier_name") }}
                        <input
                            v-model="supplierCodeForm.supplier_name"
                            type="text"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </label>
                    <div
                        v-if="supplierCodeForm.errors.supplier_code"
                        class="mt-1 text-sm text-red-600"
                    >
                        {{ supplierCodeForm.errors.supplier_code }}
                    </div>
                    <button
                        type="submit"
                        :disabled="supplierCodeForm.processing"
                        class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                    >
                        {{ $t("catalog.add_supplier_code") }}
                    </button>
                </form>
            </section>

            <section class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <h2 class="text-base font-semibold">{{ $t("purchasing.supplier_prices") }}</h2>
                <div class="mt-3 flex flex-wrap gap-4 text-sm">
                    <p>
                        <span class="text-slate-500">{{ $t("purchasing.last_from_any") }}:</span>
                        <span class="font-medium">
                            {{ money(supplier_prices.summary.last_from_any?.cost, null) }}
                        </span>
                        <span v-if="supplier_prices.summary.last_from_any !== null">
                            ({{ supplier_prices.summary.last_from_any.date }})
                        </span>
                    </p>
                    <p>
                        <span class="text-slate-500">{{ $t("purchasing.lowest_12m") }}:</span>
                        <span class="font-medium">
                            {{ money(supplier_prices.summary.lowest_12m, null) }}
                        </span>
                    </p>
                    <p>
                        <span class="text-slate-500">{{ $t("purchasing.average_cost") }}:</span>
                        <span class="font-medium">
                            {{ money(supplier_prices.summary.average_cost, null) }}
                        </span>
                    </p>
                </div>

                <svg
                    v-if="sparklinePoints !== ''"
                    viewBox="0 0 100 40"
                    class="mt-3 h-16 w-full rounded-lg border border-slate-200"
                    role="img"
                    :aria-label="$t('purchasing.price_history')"
                >
                    <polyline
                        :points="sparklinePoints"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="1"
                    />
                </svg>

                <EmptyState
                    v-if="supplier_prices.history.length === 0"
                    :title="$t('purchasing.price_history')"
                />
                <div v-else class="mt-3 overflow-x-auto rounded-xl border border-slate-200">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="bg-slate-50 text-start">
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("purchasing.date") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("purchasing.supplier") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("purchasing.cost_snapshot") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("purchasing.document_number") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("purchasing.currency") }}
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="row in supplier_prices.history"
                                :key="row.invoice_id + '-' + row.document_number"
                                class="border-t border-slate-200"
                            >
                                <td class="px-4 py-2">{{ row.date }}</td>
                                <td class="px-4 py-2">{{ row.supplier_name }}</td>
                                <td class="px-4 py-2">{{ money(row.cost, null) }}</td>
                                <td class="px-4 py-2">{{ row.document_number }}</td>
                                <td class="px-4 py-2">{{ row.currency }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <h3 class="mt-6 text-base font-semibold">
                    {{ $t("purchasing.verified_quote") }}
                </h3>
                <ul
                    v-if="supplier_prices.quotes.length > 0"
                    class="mt-3 flex flex-col gap-2 text-sm"
                >
                    <li
                        v-for="quote in supplier_prices.quotes"
                        :key="quote.id"
                        class="rounded-lg bg-slate-50 px-3 py-2 font-medium"
                    >
                        {{ quote.supplier_name }} — {{ quote.price }} {{ quote.currency }}
                        <span v-if="quote.verified">({{ $t("purchasing.verified") }})</span>
                        <span v-else>({{ $t("purchasing.unverified_quote") }})</span>
                        <span v-if="quote.valid_from">
                            · {{ $t("purchasing.valid_from") }} {{ quote.valid_from }}
                        </span>
                        <span v-if="quote.valid_until">
                            · {{ $t("purchasing.valid_until") }} {{ quote.valid_until }}
                        </span>
                    </li>
                </ul>
                <form
                    v-if="canManageSupplierPrices"
                    class="mt-4 flex flex-col gap-4 border-t border-slate-200 pt-4"
                    novalidate
                    @submit.prevent="submitQuote"
                >
                    <label class="block text-sm font-medium text-slate-700">
                        {{ $t("purchasing.supplier") }}
                        <select
                            v-model="quoteForm.supplier_id"
                            required
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option value="">—</option>
                            <option
                                v-for="supplier in suppliers"
                                :key="supplier.id"
                                :value="supplier.id"
                            >
                                {{ supplier.name }}
                            </option>
                        </select>
                    </label>
                    <label class="block text-sm font-medium text-slate-700">
                        {{ $t("pricing.price") }}
                        <input
                            v-model="quoteForm.price"
                            type="text"
                            inputmode="decimal"
                            required
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </label>
                    <label class="block text-sm font-medium text-slate-700">
                        {{ $t("purchasing.currency") }}
                        <input
                            v-model="quoteForm.currency"
                            type="text"
                            required
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </label>
                    <label class="block text-sm font-medium text-slate-700">
                        {{ $t("purchasing.valid_from") }}
                        <input
                            v-model="quoteForm.valid_from"
                            type="date"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </label>
                    <label class="block text-sm font-medium text-slate-700">
                        {{ $t("purchasing.valid_until") }}
                        <input
                            v-model="quoteForm.valid_until"
                            type="date"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </label>
                    <div v-if="quoteForm.errors.valid_from" class="text-sm text-red-600">
                        {{ quoteForm.errors.valid_from }}
                    </div>
                    <div v-if="quoteForm.errors.valid_until" class="text-sm text-red-600">
                        {{ quoteForm.errors.valid_until }}
                    </div>
                    <label class="flex items-center gap-2 text-sm font-medium text-slate-700">
                        <input v-model="quoteForm.verified" type="checkbox" />
                        {{ $t("purchasing.verified") }}
                    </label>
                    <button
                        type="submit"
                        :disabled="quoteForm.processing"
                        class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                    >
                        {{ $t("purchasing.add_supplier_price") }}
                    </button>
                </form>

                <h3 class="mt-6 text-base font-semibold">{{ $t("purchasing.substitutes") }}</h3>
                <EmptyState
                    v-if="supplier_prices.substitutes.length === 0"
                    :title="$t('purchasing.substitutes')"
                />
                <ul v-else class="mt-3 flex flex-col gap-2 text-sm">
                    <li
                        v-for="row in supplier_prices.substitutes"
                        :key="row.id"
                        class="rounded-lg bg-slate-50 px-3 py-2 font-medium"
                    >
                        {{ row.name_ar }} — {{ $t(`catalog.relationship_${row.type}`) }}
                    </li>
                </ul>
            </section>

            <section class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <h2 class="text-base font-semibold">{{ $t("catalog.related_products") }}</h2>
                <EmptyState
                    v-if="relationships.length === 0"
                    :title="$t('catalog.related_products')"
                />
                <ul v-else class="mt-3 flex flex-col gap-2 text-sm">
                    <li
                        v-for="row in relationships"
                        :key="row.id"
                        class="flex flex-wrap items-center justify-between gap-2 rounded-lg bg-slate-50 px-3 py-2"
                    >
                        <span class="font-medium">
                            {{ row.related_product_name }} —
                            {{ $t(`catalog.relationship_${row.type}`) }}
                        </span>
                        <Link
                            v-if="canUpdate"
                            :href="`${base}/relationships/${row.id}`"
                            method="delete"
                            as="button"
                            type="button"
                            class="rounded-lg border border-red-300 px-3 py-1.5 text-sm font-medium text-red-700 hover:bg-red-50"
                        >
                            {{ $t("app.delete") }}
                        </Link>
                    </li>
                </ul>
                <form
                    v-if="canUpdate"
                    class="mt-4 flex flex-col gap-4 border-t border-slate-200 pt-4"
                    novalidate
                    @submit.prevent="submitRelationship"
                >
                    <div class="block text-sm font-medium text-slate-700">
                        <label for="related_product_search">
                            {{ $t("catalog.related_product") }}
                        </label>
                        <input
                            id="related_product_search"
                            v-model="relatedQuery"
                            type="search"
                            required
                            :placeholder="$t('catalog.search_products')"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                            @input="onRelatedInput"
                        />
                        <p v-if="relatedSearching" class="mt-1 text-sm text-slate-500">
                            {{ $t("catalog.searching") }}
                        </p>
                        <p
                            v-else-if="relatedSearched && relatedResults.length === 0"
                            class="mt-1 text-sm text-slate-500"
                        >
                            {{ $t("catalog.no_search_results") }}
                        </p>
                        <ul v-if="relatedResults.length > 0" class="mt-2 flex flex-col gap-1">
                            <li v-for="candidate in relatedResults" :key="candidate.id">
                                <button
                                    type="button"
                                    class="w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-start text-sm hover:bg-slate-100"
                                    @click="pickRelated(candidate)"
                                >
                                    {{ candidate.name_ar }} ({{ candidate.sku }})
                                    <span v-if="candidate.barcode">
                                        — {{ candidate.barcode }}
                                    </span>
                                </button>
                            </li>
                        </ul>
                    </div>
                    <label class="block text-sm font-medium text-slate-700">
                        {{ $t("catalog.relationship_type") }}
                        <select
                            v-model="relationshipForm.type"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option v-for="type in relationshipTypes" :key="type" :value="type">
                                {{ $t(`catalog.relationship_${type}`) }}
                            </option>
                        </select>
                    </label>
                    <div
                        v-if="relationshipForm.errors.related_product_id"
                        class="mt-1 text-sm text-red-600"
                    >
                        {{ relationshipForm.errors.related_product_id }}
                    </div>
                    <button
                        type="submit"
                        :disabled="relationshipForm.processing"
                        class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                    >
                        {{ $t("catalog.add_relationship") }}
                    </button>
                </form>
            </section>

            <section class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <h2 class="text-base font-semibold">{{ $t("catalog.possible_duplicates") }}</h2>
                <EmptyState
                    v-if="duplicate_candidates.length === 0"
                    :title="$t('catalog.possible_duplicates')"
                />
                <ul v-else class="mt-3 flex flex-col gap-2 text-sm">
                    <li
                        v-for="candidate in duplicate_candidates"
                        :key="candidate.id"
                        class="flex flex-wrap items-center justify-between gap-2 rounded-lg bg-slate-50 px-3 py-2"
                    >
                        <span class="font-medium">
                            {{ candidate.name_ar }} ({{ candidate.sku }})
                            <span v-if="candidate.barcode"> — {{ candidate.barcode }} </span>
                            <span> — {{ candidate.matched_on.join(", ") }} </span>
                        </span>
                        <button
                            v-if="canArchive"
                            type="button"
                            class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                            @click="mergeDuplicateId = candidate.id"
                        >
                            {{ $t("catalog.merge") }}
                        </button>
                    </li>
                </ul>
            </section>

            <section class="rounded-xl border border-slate-200 bg-white px-4 py-4">
                <h2 class="text-base font-semibold">{{ $t("catalog.images") }}</h2>
                <EmptyState v-if="images.length === 0" :title="$t('catalog.no_images')" />
                <ul v-else class="mt-3 flex flex-col gap-2 text-sm">
                    <li
                        v-for="image in images"
                        :key="image.id"
                        class="flex flex-wrap items-center justify-between gap-2 rounded-lg bg-slate-50 px-3 py-2"
                    >
                        <span class="flex items-center gap-3 font-medium">
                            <img
                                v-if="image.mime_type.startsWith('image/')"
                                :src="image.url"
                                :alt="image.original_name"
                                class="h-16 w-16 rounded-lg border border-slate-200 object-cover"
                            />
                            {{ image.original_name }} ({{ image.size }} B)
                        </span>
                        <button
                            v-if="canDeleteImages"
                            type="button"
                            class="rounded-lg border border-red-300 px-3 py-1.5 text-sm font-medium text-red-700 hover:bg-red-50"
                            @click="deleteImageId = image.id"
                        >
                            {{ $t("app.delete") }}
                        </button>
                    </li>
                </ul>
                <form
                    v-if="canUploadImages"
                    class="mt-4 flex flex-col gap-4 border-t border-slate-200 pt-4"
                    @submit.prevent="submitImage"
                >
                    <label class="block text-sm font-medium text-slate-700">
                        {{ $t("catalog.add_image") }}
                        <input
                            type="file"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                            @change="
                                uploadForm.file =
                                    ($event.target as HTMLInputElement).files?.[0] ?? null
                            "
                        />
                    </label>
                    <div v-if="uploadForm.errors.file" class="mt-1 text-sm text-red-600">
                        {{ uploadForm.errors.file }}
                    </div>
                    <button
                        type="submit"
                        :disabled="uploadForm.processing"
                        class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                    >
                        {{ $t("catalog.add_image") }}
                    </button>
                </form>
            </section>
        </div>

        <ConfirmDialog
            :open="deleteImageId !== null"
            :title="$t('app.delete')"
            :message="$t('app.delete')"
            @cancel="deleteImageId = null"
            @confirm="confirmDeleteImage"
        />
        <ConfirmDialog
            :open="deleteAttributeId !== null"
            :title="$t('app.delete')"
            :message="$t('app.delete')"
            @cancel="deleteAttributeId = null"
            @confirm="confirmDeleteAttribute"
        />
        <ConfirmDialog
            :open="deleteAliasId !== null"
            :title="$t('app.delete')"
            :message="$t('app.delete')"
            @cancel="deleteAliasId = null"
            @confirm="confirmDeleteAlias"
        />
        <ConfirmDialog
            :open="deleteUnitId !== null"
            :title="$t('units.remove')"
            :message="$t('units.remove')"
            @cancel="deleteUnitId = null"
            @confirm="confirmDeleteUnit"
        />
        <ConfirmDialog
            :open="deletePriceId !== null"
            :title="$t('pricing.remove')"
            :message="$t('pricing.remove')"
            @cancel="deletePriceId = null"
            @confirm="confirmDeletePrice"
        />
        <ConfirmDialog
            :open="deleteSupplierCodeId !== null"
            :title="$t('app.delete')"
            :message="$t('app.delete')"
            @cancel="deleteSupplierCodeId = null"
            @confirm="confirmDeleteSupplierCode"
        />
        <ConfirmDialog
            :open="mergeDuplicateId !== null"
            :title="$t('catalog.merge')"
            :message="$t('catalog.merge_confirm')"
            @cancel="mergeDuplicateId = null"
            @confirm="confirmMerge"
        />
    </AppLayout>
</template>
