<script setup lang="ts">
import { router, useForm } from "@inertiajs/vue3";
import { computed, ref } from "vue";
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
    related_product_id: "",
    type: "substitute",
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
            supplier_id: data.supplier_id.trim() === "" ? null : Number(data.supplier_id),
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
            onSuccess: () => relationshipForm.reset(),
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
        <h1>{{ product.name_ar }}</h1>
        <p>{{ product.name_en }}</p>
        <dl>
            <dt>{{ $t("catalog.sku") }}</dt>
            <dd>{{ product.sku }}</dd>
            <dt>{{ $t("catalog.barcode") }}</dt>
            <dd>{{ product.barcode ?? "—" }}</dd>
            <dt>{{ $t("catalog.category") }}</dt>
            <dd>{{ product.category?.name_ar ?? "—" }}</dd>
            <dt>{{ $t("catalog.brand") }}</dt>
            <dd>{{ product.brand?.name ?? "—" }}</dd>
            <dt>{{ $t("catalog.product_type") }}</dt>
            <dd>{{ product.product_type }}</dd>
            <dt>{{ $t("catalog.status") }}</dt>
            <dd>{{ product.status }}</dd>
            <dt>{{ $t("catalog.minimum_stock") }}</dt>
            <dd>{{ product.minimum_stock }}</dd>
            <dt>{{ $t("catalog.reorder_quantity") }}</dt>
            <dd>{{ product.reorder_quantity }}</dd>
        </dl>
        <a :href="`${base}/edit`">{{ $t("app.edit") }}</a>

        <h2>{{ $t("catalog.variants") }}</h2>
        <EmptyState v-if="product.variants.length === 0" :title="$t('catalog.no_variants')" />
        <ul v-else>
            <li v-for="variant in product.variants" :key="variant.id">
                {{ variant.name }} — {{ variant.sku }}
                <span v-if="!variant.is_active"> ({{ $t("catalog.archived") }}) </span>
            </li>
        </ul>
        <form v-if="product.product_type === 'variant'" @submit.prevent="submitVariant">
            <label>
                {{ $t("catalog.name") }}
                <input v-model="variantForm.name" type="text" required />
            </label>
            <label>
                {{ $t("catalog.sku") }}
                <input v-model="variantForm.sku" type="text" required />
            </label>
            <label>
                {{ $t("catalog.barcode") }}
                <input v-model="variantForm.barcode" type="text" />
            </label>
            <div v-if="variantForm.errors.sku">
                {{ variantForm.errors.sku }}
            </div>
            <div v-if="variantForm.errors.barcode">
                {{ variantForm.errors.barcode }}
            </div>
            <button type="submit" :disabled="variantForm.processing">
                {{ $t("catalog.add_variant") }}
            </button>
        </form>

        <h2>{{ $t("catalog.attributes") }}</h2>
        <EmptyState v-if="product.attributes.length === 0" :title="$t('catalog.no_attributes')" />
        <ul v-else>
            <li v-for="attribute in product.attributes" :key="attribute.id">
                {{ attribute.attribute_name }} ({{ attribute.attribute_type }}):
                {{ attribute.attribute_value }}
                <button type="button" @click="deleteAttributeId = attribute.id">
                    {{ $t("app.delete") }}
                </button>
            </li>
        </ul>
        <form @submit.prevent="submitAttribute">
            <label>
                {{ $t("catalog.attribute_name") }}
                <input v-model="attributeForm.attribute_name" type="text" required />
            </label>
            <label>
                {{ $t("catalog.attribute_type") }}
                <select v-model="attributeForm.attribute_type">
                    <option value="text">text</option>
                    <option value="number">number</option>
                    <option value="boolean">boolean</option>
                    <option value="select">select</option>
                    <option value="date">date</option>
                </select>
            </label>
            <label>
                {{ $t("catalog.attribute_value") }}
                <input v-model="attributeForm.attribute_value" type="text" required />
            </label>
            <label v-if="attributeForm.attribute_type === 'select'">
                {{ $t("catalog.attribute_options") }}
                <textarea v-model="attributeForm.options" rows="3"></textarea>
            </label>
            <div v-if="attributeForm.errors.attribute_value">
                {{ attributeForm.errors.attribute_value }}
            </div>
            <div v-if="attributeForm.errors.options">
                {{ attributeForm.errors.options }}
            </div>
            <button type="submit" :disabled="attributeForm.processing">
                {{ $t("catalog.add_attribute") }}
            </button>
        </form>

        <h2>{{ $t("catalog.aliases") }}</h2>
        <EmptyState v-if="product.aliases.length === 0" :title="$t('catalog.no_aliases')" />
        <ul v-else>
            <li v-for="alias in product.aliases" :key="alias.id">
                {{ alias.alias }}
                <button type="button" @click="deleteAliasId = alias.id">
                    {{ $t("app.delete") }}
                </button>
            </li>
        </ul>
        <form @submit.prevent="submitAlias">
            <label>
                {{ $t("catalog.alias") }}
                <input v-model="aliasForm.alias" type="text" required />
            </label>
            <div v-if="aliasForm.errors.alias">
                {{ aliasForm.errors.alias }}
            </div>
            <button type="submit" :disabled="aliasForm.processing">
                {{ $t("catalog.add_alias") }}
            </button>
        </form>

        <h2>{{ $t("units.title") }}</h2>
        <EmptyState
            v-if="product.product_units.length === 0"
            :title="$t('units.empty_product_units')"
        />
        <ul v-else>
            <li v-for="row in product.product_units" :key="row.id">
                {{ row.unit_name }} ({{ row.unit_symbol }}) — {{ row.unit_role }} ×
                {{ row.conversion_factor }}
                <span v-if="row.unit_role === 'base'">({{ $t("units.base") }})</span>
                <button v-if="row.unit_role !== 'base'" type="button" @click="setBaseUnit(row.id)">
                    {{ $t("units.set_base") }}
                </button>
                <button
                    v-if="row.unit_role !== 'base'"
                    type="button"
                    @click="deleteUnitId = row.id"
                >
                    {{ $t("units.remove") }}
                </button>
            </li>
        </ul>
        <form @submit.prevent="submitUnit">
            <label>
                {{ $t("units.assign_unit") }}
                <select v-model="unitForm.unit_id" required>
                    <option value="" disabled>—</option>
                    <option v-for="unit in units" :key="unit.id" :value="unit.id">
                        {{ unit.name_ar }} ({{ unit.symbol }})
                    </option>
                </select>
            </label>
            <label>
                {{ $t("units.unit_role") }}
                <select v-model="unitForm.unit_role">
                    <option value="selling">{{ $t("units.role_selling") }}</option>
                    <option value="purchasing">{{ $t("units.role_purchasing") }}</option>
                    <option value="base">{{ $t("units.role_base") }}</option>
                </select>
            </label>
            <label>
                {{ $t("units.conversion_factor") }}
                <input v-model="unitForm.conversion_factor" type="text" />
            </label>
            <p>{{ $t("units.factor_help") }}</p>
            <label>
                {{ $t("units.barcode") }}
                <input v-model="unitForm.barcode" type="text" />
            </label>
            <div v-if="unitForm.errors.unit_id">{{ unitForm.errors.unit_id }}</div>
            <div v-if="unitForm.errors.conversion_factor">
                {{ unitForm.errors.conversion_factor }}
            </div>
            <div v-if="unitForm.errors.barcode">{{ unitForm.errors.barcode }}</div>
            <button type="submit" :disabled="unitForm.processing">
                {{ $t("units.assign_unit") }}
            </button>
        </form>

        <h2>{{ $t("pricing.prices") }}</h2>
        <a :href="`${base}/price-history`">{{ $t("pricing.history") }}</a>
        <EmptyState v-if="prices.length === 0" :title="$t('pricing.prices')" />
        <ul v-else>
            <li v-for="row in prices" :key="row.id">
                {{ row.unit_name }} / {{ row.price_list_name }} — {{ row.price }}
                <span v-if="row.variant_name"> ({{ row.variant_name }}) </span>
                <span v-if="Number(row.min_quantity) > 1"> × {{ row.min_quantity }}+ </span>
                <button type="button" @click="deletePriceId = row.id">
                    {{ $t("pricing.remove") }}
                </button>
            </li>
        </ul>
        <form @submit.prevent="submitPrice">
            <label>
                {{ $t("units.assign_unit") }}
                <select v-model="priceForm.unit_id" required>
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
            <label>
                {{ $t("pricing.title") }}
                <select v-model="priceForm.price_list_id" required>
                    <option value="" disabled>—</option>
                    <option v-for="list in price_lists" :key="list.id" :value="list.id">
                        {{ list.name }}
                    </option>
                </select>
            </label>
            <label>
                {{ $t("pricing.price") }}
                <input v-model="priceForm.price" type="text" required />
            </label>
            <p
                v-if="
                    priceForm.unit_id !== '' &&
                    priceForm.price_list_id !== '' &&
                    suggested_prices[`${priceForm.unit_id}:${priceForm.price_list_id}`]
                "
            >
                {{ $t("pricing.suggested_price") }}:
                {{ suggested_prices[`${priceForm.unit_id}:${priceForm.price_list_id}`] }}
            </p>
            <label>
                {{ $t("pricing.minimum_price") }}
                <input v-model="priceForm.minimum_price" type="text" />
            </label>
            <label>
                {{ $t("pricing.target_margin_percent") }}
                <input v-model="priceForm.target_margin_percent" type="text" />
            </label>
            <label>
                {{ $t("pricing.min_quantity") }}
                <input v-model="priceForm.min_quantity" type="text" />
            </label>
            <label>
                {{ $t("pricing.reason") }}
                <input v-model="priceForm.reason" type="text" />
            </label>
            <div v-if="priceForm.errors.price">{{ priceForm.errors.price }}</div>
            <div v-if="priceForm.errors.minimum_price">
                {{ priceForm.errors.minimum_price }}
            </div>
            <button type="submit" :disabled="priceForm.processing">
                {{ $t("pricing.set_price") }}
            </button>
        </form>

        <h2>{{ $t("catalog.supplier_codes") }}</h2>
        <EmptyState v-if="supplier_codes.length === 0" :title="$t('catalog.supplier_codes')" />
        <ul v-else>
            <li v-for="row in supplier_codes" :key="row.id">
                {{
                    row.supplier_id === null
                        ? "—"
                        : $t("catalog.supplier_number", { id: String(row.supplier_id) })
                }}
                — {{ row.supplier_code }}
                <span v-if="row.supplier_name"> ({{ row.supplier_name }}) </span>
                <button type="button" @click="deleteSupplierCodeId = row.id">
                    {{ $t("app.delete") }}
                </button>
            </li>
        </ul>
        <form @submit.prevent="submitSupplierCode">
            <label>
                {{ $t("catalog.supplier_id") }}
                <input v-model="supplierCodeForm.supplier_id" type="text" />
            </label>
            <label>
                {{ $t("catalog.supplier_code") }}
                <input v-model="supplierCodeForm.supplier_code" type="text" required />
            </label>
            <label>
                {{ $t("catalog.supplier_name") }}
                <input v-model="supplierCodeForm.supplier_name" type="text" />
            </label>
            <div v-if="supplierCodeForm.errors.supplier_code">
                {{ supplierCodeForm.errors.supplier_code }}
            </div>
            <button type="submit" :disabled="supplierCodeForm.processing">
                {{ $t("catalog.add_supplier_code") }}
            </button>
        </form>

        <h2>{{ $t("purchasing.supplier_prices") }}</h2>
        <div class="flex flex-wrap gap-4">
            <p>
                {{ $t("purchasing.last_from_any") }}:
                {{ supplier_prices.summary.last_from_any?.cost ?? "—" }}
                <span v-if="supplier_prices.summary.last_from_any !== null">
                    ({{ supplier_prices.summary.last_from_any.date }})
                </span>
            </p>
            <p>
                {{ $t("purchasing.lowest_12m") }}:
                {{ supplier_prices.summary.lowest_12m ?? "—" }}
            </p>
            <p>
                {{ $t("purchasing.average_cost") }}:
                {{ supplier_prices.summary.average_cost ?? "—" }}
            </p>
        </div>

        <svg
            v-if="sparklinePoints !== ''"
            viewBox="0 0 100 40"
            class="h-16 w-full border"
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
        <table v-else class="w-full border">
            <thead>
                <tr class="bg-slate-100">
                    <th class="border p-2 text-start">{{ $t("purchasing.date") }}</th>
                    <th class="border p-2 text-start">{{ $t("purchasing.supplier") }}</th>
                    <th class="border p-2 text-start">{{ $t("purchasing.cost_snapshot") }}</th>
                    <th class="border p-2 text-start">{{ $t("purchasing.document_number") }}</th>
                    <th class="border p-2 text-start">{{ $t("purchasing.currency") }}</th>
                </tr>
            </thead>
            <tbody>
                <tr
                    v-for="row in supplier_prices.history"
                    :key="row.invoice_id + '-' + row.document_number"
                >
                    <td class="border p-2">{{ row.date }}</td>
                    <td class="border p-2">{{ row.supplier_name }}</td>
                    <td class="border p-2">{{ row.cost }}</td>
                    <td class="border p-2">{{ row.document_number }}</td>
                    <td class="border p-2">{{ row.currency }}</td>
                </tr>
            </tbody>
        </table>

        <h3>{{ $t("purchasing.verified_quote") }}</h3>
        <ul v-if="supplier_prices.quotes.length > 0">
            <li v-for="quote in supplier_prices.quotes" :key="quote.id">
                {{ quote.supplier_name }} — {{ quote.price }} {{ quote.currency }}
                <span v-if="quote.verified">({{ $t("purchasing.verified") }})</span>
                <span v-else>({{ $t("purchasing.unverified_quote") }})</span>
            </li>
        </ul>
        <form @submit.prevent="submitQuote">
            <label>
                {{ $t("purchasing.supplier") }}
                <select v-model="quoteForm.supplier_id" required>
                    <option value="">—</option>
                    <option v-for="supplier in suppliers" :key="supplier.id" :value="supplier.id">
                        {{ supplier.name }}
                    </option>
                </select>
            </label>
            <label>
                {{ $t("pricing.price") }}
                <input v-model="quoteForm.price" type="text" inputmode="decimal" required />
            </label>
            <label>
                {{ $t("purchasing.currency") }}
                <input v-model="quoteForm.currency" type="text" required />
            </label>
            <label>
                <input v-model="quoteForm.verified" type="checkbox" />
                {{ $t("purchasing.verified") }}
            </label>
            <button type="submit" :disabled="quoteForm.processing">
                {{ $t("purchasing.add_supplier_price") }}
            </button>
        </form>

        <h3>{{ $t("purchasing.substitutes") }}</h3>
        <EmptyState
            v-if="supplier_prices.substitutes.length === 0"
            :title="$t('purchasing.substitutes')"
        />
        <ul v-else>
            <li v-for="row in supplier_prices.substitutes" :key="row.id">
                {{ row.name_ar }} — {{ $t(`catalog.relationship_${row.type}`) }}
            </li>
        </ul>

        <h2>{{ $t("catalog.related_products") }}</h2>
        <EmptyState v-if="relationships.length === 0" :title="$t('catalog.related_products')" />
        <ul v-else>
            <li v-for="row in relationships" :key="row.id">
                {{ row.related_product_name }} — {{ $t(`catalog.relationship_${row.type}`) }}
                <Link
                    :href="`${base}/relationships/${row.id}`"
                    method="delete"
                    as="button"
                    type="button"
                >
                    {{ $t("app.delete") }}
                </Link>
            </li>
        </ul>
        <form @submit.prevent="submitRelationship">
            <label>
                {{ $t("catalog.related_product_id") }}
                <input v-model="relationshipForm.related_product_id" type="text" required />
            </label>
            <label>
                {{ $t("catalog.relationship_type") }}
                <select v-model="relationshipForm.type">
                    <option v-for="type in relationshipTypes" :key="type" :value="type">
                        {{ $t(`catalog.relationship_${type}`) }}
                    </option>
                </select>
            </label>
            <div v-if="relationshipForm.errors.related_product_id">
                {{ relationshipForm.errors.related_product_id }}
            </div>
            <button type="submit" :disabled="relationshipForm.processing">
                {{ $t("catalog.add_relationship") }}
            </button>
        </form>

        <h2>{{ $t("catalog.possible_duplicates") }}</h2>
        <EmptyState
            v-if="duplicate_candidates.length === 0"
            :title="$t('catalog.possible_duplicates')"
        />
        <ul v-else>
            <li v-for="candidate in duplicate_candidates" :key="candidate.id">
                {{ candidate.name_ar }} ({{ candidate.sku }})
                <span v-if="candidate.barcode"> — {{ candidate.barcode }} </span>
                <span> — {{ candidate.matched_on.join(", ") }} </span>
                <button type="button" @click="mergeDuplicateId = candidate.id">
                    {{ $t("catalog.merge") }}
                </button>
            </li>
        </ul>

        <h2>{{ $t("catalog.images") }}</h2>
        <EmptyState v-if="images.length === 0" :title="$t('catalog.no_images')" />
        <ul v-else>
            <li v-for="image in images" :key="image.id">
                {{ image.original_name }} ({{ image.size }} B)
                <button type="button" @click="deleteImageId = image.id">
                    {{ $t("app.delete") }}
                </button>
            </li>
        </ul>
        <form @submit.prevent="submitImage">
            <label>
                {{ $t("catalog.add_image") }}
                <input
                    type="file"
                    @change="
                        uploadForm.file = ($event.target as HTMLInputElement).files?.[0] ?? null
                    "
                />
            </label>
            <div v-if="uploadForm.errors.file">
                {{ uploadForm.errors.file }}
            </div>
            <button type="submit" :disabled="uploadForm.processing">
                {{ $t("catalog.add_image") }}
            </button>
        </form>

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
