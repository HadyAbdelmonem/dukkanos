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
        <h1>{{ props.import.original_filename }}</h1>
        <p>{{ $t("catalog.import_status") }}: {{ props.import.status }}</p>
        <p>{{ props.import.valid_rows }} / {{ props.import.total_rows }}</p>
        <p v-if="props.import.error">{{ props.import.error }}</p>
        <a
            v-if="props.import.has_error_file"
            :href="`/businesses/${props.business.id}/catalog/imports/${props.import.id}/errors`"
        >
            {{ $t("catalog.import_error_file") }}
        </a>

        <form
            v-if="props.import.status === 'pending' || props.import.status === 'failed'"
            @submit.prevent="submitApply"
        >
            <label>
                {{ $t("catalog.duplicate_mode") }}
                <select v-model="form.duplicate_mode">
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
            </label>
            <button type="submit" :disabled="form.processing">
                {{ $t("catalog.import_apply") }}
            </button>
        </form>

        <EmptyState
            v-if="!props.import.preview || props.import.preview.length === 0"
            :title="$t('catalog.import')"
        />
        <ul v-else>
            <li v-for="row in props.import.preview" :key="row.row">
                {{ row.row }} — {{ row.name_ar }} ({{ row.sku }})
                <span v-for="error in row.errors" :key="error">
                    {{ error }}
                </span>
            </li>
        </ul>
    </AppLayout>
</template>
