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
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-6">
            <div
                class="flex items-center justify-between rounded-xl border border-slate-200 bg-white px-4 py-3"
            >
                <h1 class="text-2xl font-bold">{{ $t("catalog.import") }}</h1>
                <div class="flex items-center gap-2">
                    <a
                        :href="`/businesses/${props.business.id}/catalog/imports/template`"
                        class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    >
                        {{ $t("catalog.import_template") }}
                    </a>
                    <a
                        :href="`/businesses/${props.business.id}/catalog/export`"
                        class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    >
                        {{ $t("catalog.export") }}
                    </a>
                </div>
            </div>

            <p
                class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900"
            >
                {{ $t("catalog.import_guidance") }}
            </p>

            <form
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-3"
                @submit.prevent="submitUpload"
            >
                <div>
                    <label for="file" class="block text-sm font-medium text-slate-700">
                        {{ $t("catalog.import_upload") }}
                    </label>
                    <input
                        id="file"
                        type="file"
                        accept=".xlsx,.csv"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        @change="
                            (event) => {
                                const target = event.target as HTMLInputElement;
                                form.file = target.files?.[0] ?? null;
                            }
                        "
                    />
                    <p v-if="form.errors.file" class="mt-1 text-sm text-red-600">
                        {{ form.errors.file }}
                    </p>
                </div>
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="self-start rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                >
                    {{ $t("catalog.import_upload") }}
                </button>
            </form>

            <EmptyState v-if="imports.length === 0" :title="$t('catalog.import_no_imports')" />
            <ul v-else class="flex flex-col gap-3">
                <li
                    v-for="row in imports"
                    :key="row.id"
                    class="flex items-center justify-between gap-4 rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm"
                >
                    <div>
                        <a
                            :href="`/businesses/${props.business.id}/catalog/imports/${row.id}`"
                            class="font-medium text-slate-900 hover:underline"
                        >
                            {{ row.original_filename }}
                        </a>
                        <span class="text-slate-500">
                            —
                            <span
                                class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700"
                            >
                                {{ $t(`catalog.import_status_${row.status}`) }}
                            </span>
                            — {{ $t("catalog.import_processed_rows") }}: {{ row.processed_rows }}/{{
                                row.total_rows
                            }}
                            — {{ $t("catalog.import_created_count") }}: {{ row.created_count }} —
                            {{ $t("catalog.import_updated_count") }}: {{ row.updated_count }} —
                            {{ $t("catalog.import_skipped_count") }}: {{ row.skipped_count }} —
                            {{ $t("catalog.import_failed_count") }}: {{ row.failed_count }}
                        </span>
                        <span v-if="row.error" class="text-red-600">{{ row.error }}</span>
                    </div>
                    <a
                        v-if="row.has_error_file"
                        :href="`/businesses/${props.business.id}/catalog/imports/${row.id}/errors`"
                        class="shrink-0 rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    >
                        {{ $t("catalog.import_error_file") }}
                    </a>
                </li>
            </ul>
        </div>
    </AppLayout>
</template>
