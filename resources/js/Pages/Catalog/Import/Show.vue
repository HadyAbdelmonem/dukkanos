<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";
import EmptyState from "../../../components/ui/EmptyState.vue";

// Import preview (F3.7): the dry-run summary + the first 20
// rows with their per-row errors. Applying picks a duplicate
// decision and dispatches the queued job.
interface PreviewRow {
    row: number;
    name_ar: string | null;
    sku: string | null;
    errors: string[];
}

interface ImportDetail {
    id: number;
    original_filename: string;
    status: string;
    duplicate_mode: string | null;
    total_rows: number;
    valid_rows: number;
    invalid_rows: number;
    processed_rows: number;
    created_count: number;
    updated_count: number;
    skipped_count: number;
    failed_count: number;
    preview: PreviewRow[] | null;
    new_brands: string[];
    created_brands: string[];
    new_categories: string[];
    created_categories: string[];
    error: string | null;
    has_error_file: boolean;
}

const props = defineProps<{
    business: { id: number; name: string };
    import: ImportDetail;
}>();

const form = useForm({
    duplicate_mode: "skip",
});

function submitApply(): void {
    form.post(`/businesses/${props.business.id}/catalog/imports/${props.import.id}/apply`, {
        preserveScroll: true,
    });
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-5xl flex-col gap-6">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <h1 class="text-2xl font-bold">{{ props.import.original_filename }}</h1>
                <p class="mt-1 text-sm text-slate-500">
                    {{ $t("catalog.import_status") }}: {{ props.import.status }}
                </p>
                <p class="mt-1 text-sm text-slate-500">
                    {{ props.import.valid_rows }} / {{ props.import.total_rows }}
                </p>
                <p v-if="props.import.error" class="mt-1 text-sm text-red-600">
                    {{ props.import.error }}
                </p>
                <a
                    v-if="props.import.has_error_file"
                    :href="`/businesses/${props.business.id}/catalog/imports/${props.import.id}/errors`"
                    class="mt-2 inline-block rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                >
                    {{ $t("catalog.import_error_file") }}
                </a>
            </div>

            <div
                v-if="props.import.status === 'pending' && props.import.new_brands.length > 0"
                class="rounded-xl border border-slate-200 bg-white px-4 py-3"
            >
                <h2 class="text-base font-bold">{{ $t("catalog.import_new_brands") }}</h2>
                <p class="mt-1 text-sm text-slate-500">
                    {{ $t("catalog.import_new_brands_hint") }}
                </p>
                <ul class="mt-2 flex flex-col gap-1 text-sm">
                    <li v-for="name in props.import.new_brands" :key="name">{{ name }}</li>
                </ul>
            </div>

            <div
                v-if="
                    (props.import.status === 'completed' || props.import.status === 'failed') &&
                    props.import.created_brands.length > 0
                "
                class="rounded-xl border border-slate-200 bg-white px-4 py-3"
            >
                <h2 class="text-base font-bold">{{ $t("catalog.import_created_brands") }}</h2>
                <ul class="mt-2 flex flex-col gap-1 text-sm">
                    <li v-for="name in props.import.created_brands" :key="name">{{ name }}</li>
                </ul>
            </div>

            <div
                v-if="props.import.status === 'pending' && props.import.new_categories.length > 0"
                class="rounded-xl border border-slate-200 bg-white px-4 py-3"
            >
                <h2 class="text-base font-bold">{{ $t("catalog.import_new_categories") }}</h2>
                <p class="mt-1 text-sm text-slate-500">
                    {{ $t("catalog.import_new_categories_hint") }}
                </p>
                <ul class="mt-2 flex flex-col gap-1 text-sm">
                    <li v-for="name in props.import.new_categories" :key="name">{{ name }}</li>
                </ul>
            </div>

            <div
                v-if="
                    (props.import.status === 'completed' || props.import.status === 'failed') &&
                    props.import.created_categories.length > 0
                "
                class="rounded-xl border border-slate-200 bg-white px-4 py-3"
            >
                <h2 class="text-base font-bold">{{ $t("catalog.import_created_categories") }}</h2>
                <ul class="mt-2 flex flex-col gap-1 text-sm">
                    <li v-for="name in props.import.created_categories" :key="name">{{ name }}</li>
                </ul>
            </div>

            <form
                v-if="props.import.status === 'pending' || props.import.status === 'failed'"
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-3"
                @submit.prevent="submitApply"
            >
                <div>
                    <label for="duplicate_mode" class="block text-sm font-medium text-slate-700">
                        {{ $t("catalog.duplicate_mode") }}
                    </label>
                    <select
                        id="duplicate_mode"
                        v-model="form.duplicate_mode"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option value="skip">
                            {{ $t("catalog.duplicate_skip") }}
                        </option>
                        <option value="update">
                            {{ $t("catalog.duplicate_update") }}
                        </option>
                        <option value="create">
                            {{ $t("catalog.duplicate_create") }}
                        </option>
                    </select>
                </div>
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                >
                    {{ $t("catalog.import_apply") }}
                </button>
            </form>

            <EmptyState
                v-if="!props.import.preview || props.import.preview.length === 0"
                :title="$t('catalog.import')"
            />
            <ul v-else class="flex flex-col gap-3">
                <li
                    v-for="row in props.import.preview"
                    :key="row.row"
                    class="rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm"
                >
                    {{ row.row }} — {{ row.name_ar }} ({{ row.sku }})
                    <span v-for="error in row.errors" :key="error" class="text-red-600">
                        {{ error }}
                    </span>
                </li>
            </ul>
        </div>
    </AppLayout>
</template>
