<script setup lang="ts">
import { router, useForm } from "@inertiajs/vue3";
import { ref } from "vue";
import AppLayout from "../../../Layouts/AppLayout.vue";
import ConfirmDialog from "../../../components/ui/ConfirmDialog.vue";
import EmptyState from "../../../components/ui/EmptyState.vue";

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
    total: number;
}

const props = defineProps<{
    business: { id: number; name: string };
    attachments: Paginator;
}>();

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

            <EmptyState
                v-if="props.attachments.data.length === 0"
                :title="$t('attachments.no_attachments')"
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
                                {{ row.created_at }}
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

            <div
                v-if="props.attachments.last_page > 1"
                class="flex items-center justify-between text-sm"
            >
                <a
                    v-if="props.attachments.prev_page_url"
                    :href="props.attachments.prev_page_url"
                    class="rounded-lg border border-slate-300 px-3 py-1.5 font-medium text-slate-700 hover:bg-slate-50"
                >
                    {{ $t("audit.previous") }}
                </a>
                <span v-else class="px-3 py-1.5 text-slate-400">{{ $t("audit.previous") }}</span>
                <span class="text-slate-500">
                    {{ $t("audit.page") }} {{ props.attachments.current_page }} {{ $t("audit.of") }}
                    {{ props.attachments.last_page }}
                </span>
                <a
                    v-if="props.attachments.next_page_url"
                    :href="props.attachments.next_page_url"
                    class="rounded-lg border border-slate-300 px-3 py-1.5 font-medium text-slate-700 hover:bg-slate-50"
                >
                    {{ $t("audit.next") }}
                </a>
                <span v-else class="px-3 py-1.5 text-slate-400">{{ $t("audit.next") }}</span>
            </div>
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
