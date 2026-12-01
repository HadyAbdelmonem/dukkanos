<script setup lang="ts">
import { router } from "@inertiajs/vue3";
import { ref } from "vue";
import AppLayout from "../../../Layouts/AppLayout.vue";
import ConfirmDialog from "../../../components/ui/ConfirmDialog.vue";
import EmptyState from "../../../components/ui/EmptyState.vue";

// Products (F3.1). Filter by status, category and type.
interface ProductRow {
    id: number;
    name_ar: string;
    sku: string;
    product_type: string;
    status: string;
    category: { id: number; name_ar: string } | null;
    brand: { id: number; name: string } | null;
}

interface Paginator {
    data: ProductRow[];
    current_page: number;
    last_page: number;
    prev_page_url: string | null;
    next_page_url: string | null;
    total: number;
}

const props = defineProps<{
    business: { id: number; name: string };
    products: Paginator;
    categories: { id: number; name_ar: string }[];
    filters: { status?: string; category_id?: string; type?: string };
}>();

const status = ref(props.filters.status ?? "");
const categoryId = ref(props.filters.category_id ?? "");
const type = ref(props.filters.type ?? "");
const archiveId = ref<number | null>(null);

function applyFilters(): void {
    router.get(
        `/businesses/${props.business.id}/products`,
        {
            status: status.value || undefined,
            category_id: categoryId.value || undefined,
            type: type.value || undefined,
        },
        { preserveState: true },
    );
}

function confirmArchive(): void {
    if (archiveId.value === null) {
        return;
    }
    router.post(
        `/businesses/${props.business.id}/products/${archiveId.value}/archive`,
        {},
        { preserveScroll: true },
    );
    archiveId.value = null;
}

// Barcode labels (F3.8): select products on this page
// and open the print sheet with one copy each.
const selectedIds = ref<number[]>([]);
const copies = ref(1);

function printLabels(): void {
    router.get(`/businesses/${props.business.id}/catalog/labels/print`, {
        items: selectedIds.value.map((id) => ({
            product_id: id,
            copies: copies.value,
        })),
    });
}
</script>

<template>
    <AppLayout :title="$t('catalog.products')">
        <h1>{{ $t("catalog.products") }}</h1>
        <a :href="`/businesses/${business.id}/catalog/imports`">
            {{ $t("catalog.import") }}
        </a>
        <a :href="`/businesses/${business.id}/catalog/export`">
            {{ $t("catalog.export") }}
        </a>
        <a :href="`/businesses/${props.business.id}/search`">{{ $t("search.title") }}</a>

        <a :href="`/businesses/${business.id}/products/create`">
            {{ $t("catalog.create_product") }}
        </a>
        <a :href="`/businesses/${business.id}/catalog/labels`">
            {{ $t("catalog.label_templates") }}
        </a>

        <form @submit.prevent="printLabels">
            <label>
                {{ $t("catalog.label_copies") }}
                <input v-model.number="copies" type="number" min="1" max="99" />
            </label>
            <button type="submit" :disabled="selectedIds.length === 0">
                {{ $t("catalog.label_print") }}
            </button>
        </form>

        <form @submit.prevent="applyFilters">
            <label>
                {{ $t("catalog.status") }}
                <select v-model="status">
                    <option value="">{{ $t("app.all") }}</option>
                    <option value="active">{{ $t("catalog.active") }}</option>
                    <option value="archived">{{ $t("catalog.archived") }}</option>
                </select>
            </label>
            <label>
                {{ $t("catalog.category") }}
                <select v-model="categoryId">
                    <option value="">{{ $t("app.all") }}</option>
                    <option v-for="category in categories" :key="category.id" :value="category.id">
                        {{ category.name_ar }}
                    </option>
                </select>
            </label>
            <label>
                {{ $t("catalog.product_type") }}
                <select v-model="type">
                    <option value="">{{ $t("app.all") }}</option>
                    <option value="stock">{{ $t("catalog.type_stock") }}</option>
                    <option value="service">{{ $t("catalog.type_service") }}</option>
                    <option value="variant">{{ $t("catalog.type_variant") }}</option>
                </select>
            </label>
            <button type="submit">{{ $t("app.filter") }}</button>
        </form>

        <EmptyState v-if="products.data.length === 0" :title="$t('catalog.no_products')" />

        <table v-else>
            <thead>
                <tr>
                    <th></th>
                    <th>{{ $t("catalog.name_ar") }}</th>
                    <th>{{ $t("catalog.sku") }}</th>
                    <th>{{ $t("catalog.category") }}</th>
                    <th>{{ $t("catalog.brand") }}</th>
                    <th>{{ $t("catalog.product_type") }}</th>
                    <th>{{ $t("catalog.status") }}</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="product in products.data" :key="product.id">
                    <td>
                        <input v-model="selectedIds" type="checkbox" :value="product.id" />
                    </td>
                    <td>
                        <a :href="`/businesses/${business.id}/products/${product.id}`">{{
                            product.name_ar
                        }}</a>
                    </td>
                    <td>{{ product.sku }}</td>
                    <td>{{ product.category?.name_ar ?? "—" }}</td>
                    <td>{{ product.brand?.name ?? "—" }}</td>
                    <td>{{ product.product_type }}</td>
                    <td>{{ product.status }}</td>
                    <td>
                        <a :href="`/businesses/${business.id}/products/${product.id}/edit`">{{
                            $t("app.edit")
                        }}</a>
                        <button
                            v-if="product.status === 'active'"
                            type="button"
                            @click="archiveId = product.id"
                        >
                            {{ $t("catalog.archive_product") }}
                        </button>
                    </td>
                </tr>
            </tbody>
        </table>

        <div v-if="products.last_page > 1">
            <a v-if="products.prev_page_url" :href="products.prev_page_url">{{
                $t("app.previous")
            }}</a>
            <span>{{ products.current_page }} / {{ products.last_page }}</span>
            <a v-if="products.next_page_url" :href="products.next_page_url">{{ $t("app.next") }}</a>
        </div>

        <ConfirmDialog
            :open="archiveId !== null"
            :title="$t('catalog.archive_product')"
            :message="$t('catalog.archive_product')"
            @cancel="archiveId = null"
            @confirm="confirmArchive"
        />
    </AppLayout>
</template>
