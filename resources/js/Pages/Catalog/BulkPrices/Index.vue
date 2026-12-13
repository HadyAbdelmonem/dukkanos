<script setup lang="ts">
import { router, useForm } from "@inertiajs/vue3";
import { ref } from "vue";
import AppLayout from "../../../Layouts/AppLayout.vue";
import ConfirmDialog from "../../../components/ui/ConfirmDialog.vue";
import EmptyState from "../../../components/ui/EmptyState.vue";

// Bulk price updates (F3.3, E3.5 + E3.6): filter, preview,
// confirm, apply atomically, undo by reversal.
interface CategoryOption {
    id: number;
    name_ar: string;
}

interface BrandOption {
    id: number;
    name: string;
}

interface BatchRow {
    batch_id: string;
    created_at: string;
    changes: number;
    executor_name: string | null;
    reason: string | null;
}

interface PreviewRow {
    product_price_id: number;
    product_id: number;
    product_name: string;
    unit_name: string;
    price_list_name: string;
    old_price: string;
    new_price: string;
    clamped: boolean;
}

interface SupplierOption {
    id: number;
    name: string;
}

const props = defineProps<{
    business: { id: number; name: string };
    categories: CategoryOption[];
    brands: BrandOption[];
    suppliers: SupplierOption[];
    priceLists: { id: number; name: string }[];
    batches: BatchRow[];
    preview?: PreviewRow[];
    previewInput?: Record<string, unknown>;
}>();

const form = useForm({
    category_id: "",
    brand_id: "",
    supplier_id: "" as string | number,
    price_list_id: "" as string | number,
    mode: "percentage",
    amount: "",
    rounding_step: "0.5",
    reason: "",
});

const undoBatchId = ref<string | null>(null);

function submitPreview(): void {
    form.post(`/businesses/${props.business.id}/bulk-prices/preview`, {
        preserveScroll: true,
    });
}

function submitApply(): void {
    form.post(`/businesses/${props.business.id}/bulk-prices/apply`, {
        preserveScroll: true,
    });
}

function confirmUndo(): void {
    if (undoBatchId.value === null) {
        return;
    }
    router.post(
        `/businesses/${props.business.id}/bulk-prices/${undoBatchId.value}/undo`,
        {},
        {
            preserveScroll: true,
        },
    );
    undoBatchId.value = null;
}
</script>

<template>
    <AppLayout :title="$t('pricing.bulk_title')">
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ $t("pricing.bulk_title") }}</h1>
            </div>

            <form
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-3"
                novalidate
                @submit.prevent="submitPreview"
            >
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label for="category_id" class="block text-sm font-medium text-slate-700">
                            {{ $t("pricing.filter_category") }}
                        </label>
                        <select
                            id="category_id"
                            v-model="form.category_id"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option value="">—</option>
                            <option v-for="c in categories" :key="c.id" :value="c.id">
                                {{ c.name_ar }}
                            </option>
                        </select>
                    </div>
                    <div>
                        <label for="brand_id" class="block text-sm font-medium text-slate-700">
                            {{ $t("pricing.filter_brand") }}
                        </label>
                        <select
                            id="brand_id"
                            v-model="form.brand_id"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option value="">—</option>
                            <option v-for="b in brands" :key="b.id" :value="b.id">
                                {{ b.name }}
                            </option>
                        </select>
                    </div>
                    <div>
                        <label for="supplier_id" class="block text-sm font-medium text-slate-700">
                            {{ $t("pricing.filter_supplier") }}
                        </label>
                        <select
                            id="supplier_id"
                            v-model="form.supplier_id"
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
                    </div>
                    <div>
                        <label for="price_list_id" class="block text-sm font-medium text-slate-700">
                            {{ $t("pricing.filter_price_list") }}
                        </label>
                        <select
                            id="price_list_id"
                            v-model="form.price_list_id"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option value="">—</option>
                            <option v-for="list in priceLists" :key="list.id" :value="list.id">
                                {{ list.name }}
                            </option>
                        </select>
                        <p v-if="form.errors.price_list_id" class="mt-1 text-sm text-red-600">
                            {{ form.errors.price_list_id }}
                        </p>
                    </div>
                    <div>
                        <label for="mode" class="block text-sm font-medium text-slate-700">
                            {{ $t("pricing.mode") }}
                        </label>
                        <select
                            id="mode"
                            v-model="form.mode"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option value="percentage">
                                {{ $t("pricing.mode_percentage") }}
                            </option>
                            <option value="fixed">{{ $t("pricing.mode_fixed") }}</option>
                        </select>
                    </div>
                    <div>
                        <label for="amount" class="block text-sm font-medium text-slate-700">
                            {{ $t("pricing.amount") }}
                        </label>
                        <input
                            id="amount"
                            v-model="form.amount"
                            type="text"
                            required
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <p v-if="form.errors.amount" class="mt-1 text-sm text-red-600">
                            {{ form.errors.amount }}
                        </p>
                    </div>
                    <div>
                        <label for="rounding_step" class="block text-sm font-medium text-slate-700">
                            {{ $t("pricing.rounding_step") }}
                        </label>
                        <select
                            id="rounding_step"
                            v-model="form.rounding_step"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option value="0.01">0.01</option>
                            <option value="0.05">0.05</option>
                            <option value="0.25">0.25</option>
                            <option value="0.5">0.5</option>
                            <option value="1">1</option>
                        </select>
                    </div>
                    <div>
                        <label for="reason" class="block text-sm font-medium text-slate-700">
                            {{ $t("pricing.reason") }}
                        </label>
                        <input
                            id="reason"
                            v-model="form.reason"
                            type="text"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </div>
                </div>
                <p v-if="form.errors.category_id" class="text-sm text-red-600">
                    {{ form.errors.category_id }}
                </p>
                <p v-if="form.errors.brand_id" class="text-sm text-red-600">
                    {{ form.errors.brand_id }}
                </p>
                <p v-if="form.errors.supplier_id" class="text-sm text-red-600">
                    {{ form.errors.supplier_id }}
                </p>
                <p v-if="form.errors.mode" class="text-sm text-red-600">{{ form.errors.mode }}</p>
                <p v-if="form.errors.rounding_step" class="text-sm text-red-600">
                    {{ form.errors.rounding_step }}
                </p>
                <p v-if="form.errors.reason" class="text-sm text-red-600">
                    {{ form.errors.reason }}
                </p>
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                >
                    {{ $t("pricing.bulk_preview") }}
                </button>
            </form>

            <div v-if="preview" class="flex flex-col gap-4">
                <h2 class="text-base font-semibold">{{ $t("pricing.bulk_preview") }}</h2>
                <EmptyState v-if="preview.length === 0" :title="$t('pricing.no_preview')" />
                <div v-else class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="border-b border-slate-200 bg-slate-50 text-start">
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("catalog.products") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("units.title") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("pricing.title") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("pricing.before") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500">
                                    {{ $t("pricing.after") }}
                                </th>
                                <th class="px-4 py-2 text-start font-medium text-slate-500"></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="row in preview"
                                :key="row.product_price_id"
                                class="border-t border-slate-200"
                            >
                                <td class="px-4 py-2 font-medium">{{ row.product_name }}</td>
                                <td class="px-4 py-2">{{ row.unit_name }}</td>
                                <td class="px-4 py-2">{{ row.price_list_name }}</td>
                                <td class="px-4 py-2">{{ row.old_price }}</td>
                                <td class="px-4 py-2">{{ row.new_price }}</td>
                                <td class="px-4 py-2">
                                    <span v-if="row.clamped">{{ $t("pricing.clamped") }}</span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <button
                    v-if="preview.length > 0"
                    type="button"
                    class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                    @click="submitApply"
                >
                    {{ $t("pricing.bulk_apply") }}
                </button>
            </div>

            <h2 class="text-base font-semibold">{{ $t("pricing.batches") }}</h2>
            <EmptyState v-if="batches.length === 0" :title="$t('pricing.no_batches')" />
            <ul v-else class="flex flex-col gap-3">
                <li
                    v-for="batch in batches"
                    :key="batch.batch_id"
                    class="flex items-center justify-between gap-4 rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm"
                >
                    <span>
                        {{ $datetime(batch.created_at) }} — {{ batch.changes }}
                        {{ $t("pricing.batch_changes") }}
                        <span v-if="batch.executor_name">
                            — {{ $t("pricing.batch_executor") }}: {{ batch.executor_name }}
                        </span>
                        <span v-if="batch.reason">
                            — {{ $t("pricing.batch_reason") }}: {{ batch.reason }}
                        </span>
                    </span>
                    <button
                        type="button"
                        class="shrink-0 rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                        @click="undoBatchId = batch.batch_id"
                    >
                        {{ $t("pricing.undo") }}
                    </button>
                </li>
            </ul>
        </div>

        <ConfirmDialog
            :open="undoBatchId !== null"
            :title="$t('pricing.undo')"
            :message="$t('pricing.undo_confirm')"
            @cancel="undoBatchId = null"
            @confirm="confirmUndo"
        />
    </AppLayout>
</template>
