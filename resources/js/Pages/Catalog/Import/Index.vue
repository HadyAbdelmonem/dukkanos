<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import AppLayout from "../../../Layouts/AppLayout.vue";
import EmptyState from "../../../components/ui/EmptyState.vue";

// Catalog import (F3.7): upload an xlsx/csv file, review the
// dry-run preview on the import page, then apply it with a
// duplicate decision. The apply runs as a queued job; the
// list below shows each import's progress and outcome counts.
interface ImportRow {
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
    error: string | null;
    has_error_file: boolean;
    created_at: string;
}

const props = defineProps<{
    business: { id: number; name: string };
    imports: ImportRow[];
}>();

const form = useForm({
    file: null as File | null,
});

function submitUpload(): void {
    form.post(`/businesses/${props.business.id}/catalog/imports`, {
        preserveScroll: true,
    });
}
</script>

<template>
    <AppLayout>
        <h1>{{ $t("catalog.import") }}</h1>
        <a :href="`/businesses/${props.business.id}/catalog/imports/template`">
            {{ $t("catalog.import_template") }}
        </a>
        <a :href="`/businesses/${props.business.id}/catalog/export`">
            {{ $t("catalog.export") }}
        </a>

        <form @submit.prevent="submitUpload">
            <label>
                {{ $t("catalog.import_upload") }}
                <input
                    type="file"
                    accept=".xlsx,.csv"
                    @change="
                        (event) => {
                            const target = event.target as HTMLInputElement;
                            form.file = target.files?.[0] ?? null;
                        }
                    "
                />
            </label>
            <span v-if="form.errors.file">{{ form.errors.file }}</span>
            <button type="submit" :disabled="form.processing">
                {{ $t("catalog.import_upload") }}
            </button>
        </form>

        <EmptyState v-if="imports.length === 0" :title="$t('catalog.import')" />
        <ul v-else>
            <li v-for="row in imports" :key="row.id">
                <a :href="`/businesses/${props.business.id}/catalog/imports/${row.id}`">
                    {{ row.original_filename }}
                </a>
                — {{ row.status }} — {{ row.processed_rows }}/{{ row.total_rows }} —
                {{ row.created_count }} / {{ row.updated_count }} / {{ row.skipped_count }} /
                {{ row.failed_count }}
                <span v-if="row.error">{{ row.error }}</span>
                <a
                    v-if="row.has_error_file"
                    :href="`/businesses/${props.business.id}/catalog/imports/${row.id}/errors`"
                >
                    {{ $t("catalog.import_error_file") }}
                </a>
            </li>
        </ul>
    </AppLayout>
</template>
