<script setup lang="ts">
import { money } from "../../../utils/format";
import { router, useForm } from "@inertiajs/vue3";
import { ref } from "vue";
import SalesFormErrors from "../../../Components/Sales/SalesFormErrors.vue";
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
    stock_on_hand: string;
    sale_price: string | null;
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
    filters: { status?: string; category_id?: string; type?: string; search?: string | null };
    canCreate: boolean;
    canUpdate: boolean;
    canArchive: boolean;
    canImport: boolean;
    canExport: boolean;
    canPrintLabels: boolean;
}>();

const search = ref(props.filters.search ?? "");
const status = ref(props.filters.status ?? "");
const categoryId = ref(props.filters.category_id ?? "");
const type = ref(props.filters.type ?? "");
const archiveId = ref<number | null>(null);

function applyFilters(): void {
    router.get(
        `/businesses/${props.business.id}/products`,
        {
            search: search.value.trim() || undefined,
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
const restoreForm = useForm({});

function restore(id: number): void {
    if (restoreForm.processing) return;
    restoreForm.post(`/businesses/${props.business.id}/products/${id}/restore`, {
        preserveScroll: true,
    });
}
</script>

<template>
    <AppLayout :title="$t('catalog.products')">
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-6">
            <SalesFormErrors :errors="restoreForm.errors" />
            <div class="flex flex-wrap items-start justify-between gap-4">
                <h1 class="text-2xl font-bold">{{ $t("catalog.products") }}</h1>
                <a
                    v-if="canCreate"
                    :href="`/businesses/${business.id}/products/create`"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                >
                    {{ $t("catalog.create_product") }}
                </a>
            </div>

            <div class="flex flex-wrap gap-2">
                <a
                    v-if="canImport"
                    :href="`/businesses/${business.id}/catalog/imports`"
                    class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                >
                    {{ $t("catalog.import") }}
                </a>
                <a
                    v-if="canExport"
                    :href="`/businesses/${business.id}/catalog/export`"
                    class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                >
                    {{ $t("catalog.export") }}
                </a>
                <a
                    :href="`/businesses/${props.business.id}/search`"
                    class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                >
                    {{ $t("search.title") }}
                </a>
                <a
                    v-if="canPrintLabels"
                    :href="`/businesses/${business.id}/catalog/labels`"
                    class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                >
                    {{ $t("catalog.label_templates") }}
                </a>
            </div>

            <form
                v-if="canPrintLabels"
                class="flex flex-wrap items-end gap-3 rounded-xl border border-slate-200 bg-white px-4 py-4"
                @submit.prevent="printLabels"
            >
                <label class="block text-sm font-medium text-slate-700">
                    {{ $t("catalog.label_copies") }}
                    <input
                        v-model.number="copies"
                        type="number"
                        min="1"
                        max="99"
                        class="mt-1 w-24 rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </label>
                <button
                    type="submit"
                    :disabled="selectedIds.length === 0"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                >
                    {{ $t("catalog.label_print") }}
                </button>
            </form>

            <form
                class="flex flex-wrap items-end gap-3 rounded-xl border border-slate-200 bg-white px-4 py-4"
                @submit.prevent="applyFilters"
            >
                <label class="block text-sm font-medium text-slate-700">
                    {{ $t("app.actions.search") }}
                    <input
                        v-model="search"
                        type="search"
                        :placeholder="$t('catalog.search_products')"
                        class="mt-1 w-64 rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    />
                </label>
                <label class="block text-sm font-medium text-slate-700">
                    {{ $t("catalog.status") }}
                    <select
                        v-model="status"
                        class="mt-1 rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option value="">{{ $t("app.all") }}</option>
                        <option value="active">{{ $t("catalog.active") }}</option>
                        <option value="archived">{{ $t("catalog.archived") }}</option>
                    </select>
                </label>
                <label class="block text-sm font-medium text-slate-700">
                    {{ $t("catalog.category") }}
                    <select
                        v-model="categoryId"
                        class="mt-1 rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option value="">{{ $t("app.all") }}</option>
                        <option
                            v-for="category in categories"
                            :key="category.id"
                            :value="category.id"
                        >
                            {{ category.name_ar }}
                        </option>
                    </select>
                </label>
                <label class="block text-sm font-medium text-slate-700">
                    {{ $t("catalog.product_type") }}
                    <select
                        v-model="type"
                        class="mt-1 rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option value="">{{ $t("app.all") }}</option>
                        <option value="stock">{{ $t("catalog.type_stock") }}</option>
                        <option value="service">{{ $t("catalog.type_service") }}</option>
                        <option value="variant">{{ $t("catalog.type_variant") }}</option>
                    </select>
                </label>
                <button
                    type="submit"
                    class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                >
                    {{ $t("app.filter") }}
                </button>
            </form>

            <EmptyState v-if="products.data.length === 0" :title="$t('catalog.no_products')" />

            <div v-else class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
                <table class="w-full text-sm md:[&_td]:px-2 md:[&_th]:px-2">
                    <thead>
                        <tr class="bg-slate-50 text-start">
                            <th class="px-4 py-2 text-start font-medium text-slate-500"></th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("catalog.name_ar") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("catalog.sku") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("catalog.category") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("catalog.brand") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("catalog.stock_on_hand") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("catalog.sale_price") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("catalog.product_type") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("catalog.status") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="product in products.data"
                            :key="product.id"
                            class="border-t border-slate-200"
                        >
                            <td class="px-4 py-2">
                                <input v-model="selectedIds" type="checkbox" :value="product.id" />
                            </td>
                            <td class="px-4 py-2">
                                <a
                                    :href="`/businesses/${business.id}/products/${product.id}`"
                                    class="font-medium text-slate-900 hover:underline"
                                >
                                    {{ product.name_ar }}
                                </a>
                            </td>
                            <td class="px-4 py-2">
                                <bdi
                                    class="max-w-full min-w-0 [overflow-wrap:anywhere] xl:whitespace-nowrap"
                                    >{{ product.sku }}</bdi
                                >
                            </td>
                            <td class="px-4 py-2">
                                <span
                                    class="max-w-full min-w-0 [overflow-wrap:anywhere] xl:whitespace-nowrap"
                                    >{{ product.category?.name_ar ?? "—" }}</span
                                >
                            </td>
                            <td class="px-4 py-2">{{ product.brand?.name ?? "—" }}</td>
                            <td class="px-4 py-2">{{ product.stock_on_hand }}</td>
                            <td class="px-4 py-2">{{ money(product.sale_price, null) }}</td>
                            <td class="px-4 py-2">
                                <span
                                    class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700"
                                >
                                    {{ $t(`catalog.type_${product.product_type}`) }}
                                </span>
                            </td>
                            <td class="px-4 py-2">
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
                            </td>
                            <td class="px-4 py-2">
                                <div class="flex items-center gap-2">
                                    <a
                                        v-if="canUpdate"
                                        :href="`/businesses/${business.id}/products/${product.id}/edit`"
                                        class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                                    >
                                        {{ $t("app.edit") }}
                                    </a>
                                    <button
                                        v-if="canArchive && product.status === 'active'"
                                        type="button"
                                        class="rounded-lg border border-red-300 px-3 py-1.5 text-sm font-medium text-red-700 hover:bg-red-50"
                                        @click="archiveId = product.id"
                                    >
                                        {{ $t("catalog.archive_product") }}
                                    </button>
                                    <button
                                        v-if="canArchive && product.status === 'archived'"
                                        type="button"
                                        :disabled="restoreForm.processing"
                                        class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium"
                                        @click="restore(product.id)"
                                    >
                                        {{ $t("catalog.reactivate") }}
                                    </button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div v-if="products.last_page > 1" class="flex items-center gap-3 text-sm">
                <a
                    v-if="products.prev_page_url"
                    :href="products.prev_page_url"
                    class="rounded-lg border border-slate-300 px-3 py-1.5 font-medium text-slate-700 hover:bg-slate-50"
                >
                    {{ $t("app.previous") }}
                </a>
                <span>{{ products.current_page }} / {{ products.last_page }}</span>
                <a
                    v-if="products.next_page_url"
                    :href="products.next_page_url"
                    class="rounded-lg border border-slate-300 px-3 py-1.5 font-medium text-slate-700 hover:bg-slate-50"
                >
                    {{ $t("app.next") }}
                </a>
            </div>
        </div>

        <ConfirmDialog
            :open="archiveId !== null"
            :title="$t('catalog.archive_product')"
            :message="$t('catalog.archive_product_confirm')"
            @cancel="archiveId = null"
            @confirm="confirmArchive"
        />
    </AppLayout>
</template>
