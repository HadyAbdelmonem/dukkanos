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

const props = defineProps<{
    business: { id: number; name: string };
    categories: CategoryOption[];
    brands: BrandOption[];
    batches: BatchRow[];
    preview?: PreviewRow[];
    previewInput?: Record<string, unknown>;
}>();

const form = useForm({
    category_id: "",
    brand_id: "",
    supplier_id: "",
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
        <h1>{{ $t("pricing.bulk_title") }}</h1>

        <form @submit.prevent="submitPreview">
            <label>
                {{ $t("pricing.filter_category") }}
                <select v-model="form.category_id">
                    <option value="">—</option>
                    <option v-for="c in categories" :key="c.id" :value="c.id">
                        {{ c.name_ar }}
                    </option>
                </select>
            </label>
            <label>
                {{ $t("pricing.filter_brand") }}
                <select v-model="form.brand_id">
                    <option value="">—</option>
                    <option v-for="b in brands" :key="b.id" :value="b.id">
                        {{ b.name }}
                    </option>
                </select>
            </label>
            <label>
                {{ $t("pricing.filter_supplier") }}
                <input v-model="form.supplier_id" type="number" min="1" />
            </label>
            <label>
                {{ $t("pricing.mode") }}
                <select v-model="form.mode">
                    <option value="percentage">{{ $t("pricing.mode_percentage") }}</option>
                    <option value="fixed">{{ $t("pricing.mode_fixed") }}</option>
                </select>
            </label>
            <label>
                {{ $t("pricing.amount") }}
                <input v-model="form.amount" type="text" required />
            </label>
            <div v-if="form.errors.amount">{{ form.errors.amount }}</div>
            <label>
                {{ $t("pricing.rounding_step") }}
                <select v-model="form.rounding_step">
                    <option value="0.01">0.01</option>
                    <option value="0.05">0.05</option>
                    <option value="0.25">0.25</option>
                    <option value="0.5">0.5</option>
                    <option value="1">1</option>
                </select>
            </label>
            <label>
                {{ $t("pricing.reason") }}
                <input v-model="form.reason" type="text" />
            </label>
            <button type="submit" :disabled="form.processing">
                {{ $t("pricing.bulk_preview") }}
            </button>
        </form>

        <div v-if="preview">
            <h2>{{ $t("pricing.bulk_preview") }}</h2>
            <EmptyState v-if="preview.length === 0" :title="$t('pricing.no_preview')" />
            <table v-else>
                <thead>
                    <tr>
                        <th>{{ $t("catalog.products") }}</th>
                        <th>{{ $t("units.title") }}</th>
                        <th>{{ $t("pricing.title") }}</th>
                        <th>{{ $t("pricing.before") }}</th>
                        <th>{{ $t("pricing.after") }}</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="row in preview" :key="row.product_price_id">
                        <td>{{ row.product_name }}</td>
                        <td>{{ row.unit_name }}</td>
                        <td>{{ row.price_list_name }}</td>
                        <td>{{ row.old_price }}</td>
                        <td>{{ row.new_price }}</td>
                        <td>
                            <span v-if="row.clamped">{{ $t("pricing.clamped") }}</span>
                        </td>
                    </tr>
                </tbody>
            </table>
            <button v-if="preview.length > 0" type="button" @click="submitApply">
                {{ $t("pricing.bulk_apply") }}
            </button>
        </div>

        <h2>{{ $t("pricing.batches") }}</h2>
        <EmptyState v-if="batches.length === 0" :title="$t('pricing.batches')" />
        <ul v-else>
            <li v-for="batch in batches" :key="batch.batch_id">
                {{ batch.batch_id }} — {{ batch.changes }} — {{ batch.created_at }}
                <button type="button" @click="undoBatchId = batch.batch_id">
                    {{ $t("pricing.undo") }}
                </button>
            </li>
        </ul>

        <ConfirmDialog
            :open="undoBatchId !== null"
            :title="$t('pricing.undo')"
            :message="$t('pricing.undo')"
            @cancel="undoBatchId = null"
            @confirm="confirmUndo"
        />
    </AppLayout>
</template>
