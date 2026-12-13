<script setup lang="ts">
import { router, useForm } from "@inertiajs/vue3";
import { ref } from "vue";
import AppLayout from "../../../Layouts/AppLayout.vue";
import ConfirmDialog from "../../../components/ui/ConfirmDialog.vue";
import EmptyState from "../../../components/ui/EmptyState.vue";
import FieldError from "../../../Components/FieldError.vue";
import Pagination from "../../../Components/Pagination.vue";

// Business documents (F2.7). Files are stored privately; the
// download links are signed URLs that expire after 30 minutes.
interface AttachmentRow {
    id: number;
    original_name: string;
    mime_type: string;
    size: number;
    uploaded_by: string | null;
    created_at: string;
    download_url: string;
}

interface Paginator {
    data: AttachmentRow[];
    current_page: number;
    last_page: number;
    prev_page_url: string | null;
    next_page_url: string | null;
    links: { url: string | null; label: string; active: boolean }[];
    total: number;
}

const props = defineProps<{
    business: { id: number; name: string };
    attachments: Paginator;
    filters: {
        q: string | null;
        uploader_id: number | null;
        date_from: string | null;
        date_to: string | null;
    };
    uploaders: { id: number; name: string }[];
}>();

// Search by filename + uploader/date filters (Batch C).
const filterForm = useForm({
    q: props.filters.q ?? "",
    uploader_id: props.filters.uploader_id ?? "",
    date_from: props.filters.date_from ?? "",
    date_to: props.filters.date_to ?? "",
});

const hasFilters = (): boolean =>
    filterForm.q !== "" ||
    filterForm.uploader_id !== "" ||
    filterForm.date_from !== "" ||
    filterForm.date_to !== "";

function applyFilters(): void {
    filterForm.get(`/businesses/${props.business.id}/attachments`, {
        preserveState: true,
        replace: true,
    });
}

function clearFilters(): void {
    filterForm.q = "";
    filterForm.uploader_id = "";
    filterForm.date_from = "";
    filterForm.date_to = "";
    applyFilters();
}

const uploadForm = useForm<{ file: File | null }>({
    file: null,
});

const deleteId = ref<number | null>(null);

function submitUpload(): void {
    uploadForm.post(`/businesses/${props.business.id}/attachments`, {
        preserveScroll: true,
        onSuccess: () => uploadForm.reset(),
    });
}

function confirmDelete(): void {
    if (deleteId.value === null) {
        return;
    }
    router.delete(`/businesses/${props.business.id}/attachments/${deleteId.value}`, {
        preserveScroll: true,
    });
    deleteId.value = null;
}

function formatSize(bytes: number): string {
    if (bytes < 1024) {
        return `${bytes} B`;
    }
    if (bytes < 1024 * 1024) {
        return `${(bytes / 1024).toFixed(1)} KB`;
    }
    return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-3xl flex-col gap-6">
            <div class="flex items-center justify-between">
                <div>
                    <h1 class="text-2xl font-bold">{{ $t("attachments.title") }}</h1>
                    <p class="mt-1 text-sm text-slate-500">{{ $t("attachments.subtitle") }}</p>
                </div>
                <a
                    :href="`/businesses/${props.business.id}`"
                    class="shrink-0 rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                >
                    {{ props.business.name }}
                </a>
            </div>

            <form
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-3"
                novalidate
                @submit.prevent="submitUpload"
            >
                <h2 class="text-base font-semibold">{{ $t("attachments.upload") }}</h2>
                <p class="text-sm text-slate-500">{{ $t("attachments.upload_hint") }}</p>
                <div>
                    <input
                        type="file"
                        accept=".jpg,.jpeg,.png,.webp,.pdf"
                        required
                        class="w-full text-sm"
                        @change="
                            (event) => {
                                uploadForm.file =
                                    (event.target as HTMLInputElement).files?.[0] ?? null;
                            }
                        "
                    />
                    <p v-if="uploadForm.errors.file" class="mt-1 text-sm text-red-600">
                        {{ uploadForm.errors.file }}
                    </p>
                </div>
                <div>
                    <button
                        type="submit"
                        :disabled="uploadForm.processing || !uploadForm.file"
                        class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 disabled:opacity-50"
                    >
                        {{ $t("attachments.upload") }}
                    </button>
                </div>
            </form>

            <form
                class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white px-4 py-3"
                @submit.prevent="applyFilters"
            >
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label for="q" class="block text-sm font-medium text-slate-700">
                            {{ $t("attachments.search_filename") }}
                        </label>
                        <input
                            id="q"
                            v-model="filterForm.q"
                            type="search"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <FieldError :message="filterForm.errors.q" />
                    </div>
                    <div>
                        <label for="uploader_id" class="block text-sm font-medium text-slate-700">
                            {{ $t("attachments.uploaded_by") }}
                        </label>
                        <select
                            id="uploader_id"
                            v-model="filterForm.uploader_id"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option value="">{{ $t("attachments.all_uploaders") }}</option>
                            <option
                                v-for="uploader in props.uploaders"
                                :key="uploader.id"
                                :value="uploader.id"
                            >
                                {{ uploader.name }}
                            </option>
                        </select>
                        <FieldError :message="filterForm.errors.uploader_id" />
                    </div>
                    <div>
                        <label for="date_from" class="block text-sm font-medium text-slate-700">
                            {{ $t("attachments.date_from") }}
                        </label>
                        <input
                            id="date_from"
                            v-model="filterForm.date_from"
                            type="date"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <FieldError :message="filterForm.errors.date_from" />
                    </div>
                    <div>
                        <label for="date_to" class="block text-sm font-medium text-slate-700">
                            {{ $t("attachments.date_to") }}
                        </label>
                        <input
                            id="date_to"
                            v-model="filterForm.date_to"
                            type="date"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                        <FieldError :message="filterForm.errors.date_to" />
                    </div>
                </div>
                <div class="flex gap-2">
                    <button
                        type="submit"
                        class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
                    >
                        {{ $t("attachments.apply_filters") }}
                    </button>
                    <button
                        type="button"
                        class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                        @click="clearFilters"
                    >
                        {{ $t("attachments.clear_filters") }}
                    </button>
                </div>
            </form>

            <EmptyState
                v-if="props.attachments.data.length === 0"
                :title="
                    hasFilters() ? $t('attachments.no_results') : $t('attachments.no_attachments')
                "
            />

            <div v-else class="overflow-hidden rounded-xl border border-slate-200 bg-white">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b border-slate-200 bg-slate-50 text-start">
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("attachments.file") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("attachments.size") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("attachments.uploaded_by") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500">
                                {{ $t("attachments.date") }}
                            </th>
                            <th class="px-4 py-2 text-start font-medium text-slate-500"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="row in props.attachments.data"
                            :key="row.id"
                            class="border-b border-slate-100 last:border-0"
                        >
                            <td class="px-4 py-2 font-medium">{{ row.original_name }}</td>
                            <td class="px-4 py-2 whitespace-nowrap text-slate-500">
                                {{ formatSize(row.size) }}
                            </td>
                            <td class="px-4 py-2 text-slate-500">{{ row.uploaded_by ?? "—" }}</td>
                            <td class="px-4 py-2 whitespace-nowrap text-slate-500">
                                {{ $datetime(row.created_at) }}
                            </td>
                            <td class="px-4 py-2 text-end whitespace-nowrap">
                                <a
                                    :href="row.download_url"
                                    class="font-medium text-slate-900 hover:underline"
                                >
                                    {{ $t("attachments.download") }}
                                </a>
                                <button
                                    type="button"
                                    class="ms-3 font-medium text-red-600 hover:underline"
                                    @click="deleteId = row.id"
                                >
                                    {{ $t("attachments.delete") }}
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <Pagination :links="props.attachments.links" />
        </div>

        <ConfirmDialog
            :open="deleteId !== null"
            :title="$t('attachments.delete')"
            :message="$t('attachments.delete_confirm')"
            :confirm-label="$t('attachments.delete')"
            @confirm="confirmDelete"
            @cancel="deleteId = null"
        />
    </AppLayout>
</template>
