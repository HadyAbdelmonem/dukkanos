<script setup lang="ts">
import { Link, useForm } from "@inertiajs/vue3";
import AppLayout from "../../../../Layouts/AppLayout.vue";

interface Submission {
    id: number;
    document_type: string;
    document_id: number;
    channel: string;
    status: string;
    submission_uuid: string | null;
    document_uuid: string | null;
    qr_code: string | null;
    attempts: number;
    last_error: string | null;
    submitted_at: string | null;
    cleared_at: string | null;
}

interface Connection {
    environment: string;
    seller_tin: string;
    branch_id: string;
    status: string;
    last_error: string | null;
}

const props = defineProps<{
    business: { id: number; name: string };
    submissions: Submission[];
    connection: Connection | null;
    counts: { submitted: number; cleared: number; rejected: number };
}>();

const retryForm = useForm({});
const pollForm = useForm({});
const cancelForm = useForm({});

function retry() {
    retryForm.post(`/businesses/${props.business.id}/einvoice-submissions/retry`);
}

function poll(id: number) {
    pollForm.post(`/businesses/${props.business.id}/einvoice-submissions/${id}/poll`);
}

function cancel(id: number) {
    cancelForm.post(`/businesses/${props.business.id}/einvoice-submissions/${id}/cancel`);
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-6xl flex-col gap-6">
            <div>
                <h1 class="text-2xl font-bold">{{ $t("einvoice.title") }}</h1>
                <p class="mt-1 text-sm text-slate-500">{{ $t("einvoice.subtitle") }}</p>
            </div>

            <p
                v-if="props.connection?.environment === 'sandbox'"
                class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800"
            >
                {{ $t("einvoice.sandbox_note") }}
            </p>
            <p
                v-else-if="props.connection?.environment === 'production'"
                class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800"
            >
                {{ $t("einvoice.production_note") }}
            </p>
            <p
                v-else
                class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800"
            >
                {{ $t("einvoice.sandbox_note") }}
            </p>

            <div class="flex flex-wrap items-center gap-3">
                <span class="text-sm text-slate-500"
                    >{{ $t("einvoice.submissions") }}: {{ props.counts.submitted }} /
                    {{ props.counts.cleared }} / {{ props.counts.rejected }}</span
                >
                <Link
                    :href="`/businesses/${props.business.id}/einvoice-connection`"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                >
                    {{ $t("einvoice.connection") }}
                </Link>
                <button
                    type="button"
                    :disabled="retryForm.processing"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 disabled:opacity-50"
                    @click="retry"
                >
                    {{ $t("einvoice.retry") }}
                </button>
            </div>

            <div class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b border-slate-200 bg-slate-50 text-start">
                            <th class="px-4 py-2 font-medium text-slate-700">
                                {{ $t("einvoice.document_type") }}
                            </th>
                            <th class="px-4 py-2 font-medium text-slate-700">
                                {{ $t("einvoice.channel") }}
                            </th>
                            <th class="px-4 py-2 font-medium text-slate-700">
                                {{ $t("einvoice.status") }}
                            </th>
                            <th class="px-4 py-2 font-medium text-slate-700">
                                {{ $t("einvoice.submission_uuid") }}
                            </th>
                            <th class="px-4 py-2 font-medium text-slate-700">
                                {{ $t("einvoice.attempts") }}
                            </th>
                            <th class="px-4 py-2 font-medium text-slate-700">
                                {{ $t("einvoice.last_error") }}
                            </th>
                            <th class="px-4 py-2 font-medium text-slate-700"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="submission in props.submissions"
                            :key="submission.id"
                            class="border-b border-slate-100 last:border-0"
                        >
                            <td class="px-4 py-2 font-medium">
                                {{ $t(`einvoice.document_${submission.document_type}`) }} #{{
                                    submission.document_id
                                }}
                            </td>
                            <td class="px-4 py-2">
                                {{ $t(`einvoice.channel_${submission.channel}`) }}
                            </td>
                            <td class="px-4 py-2">{{ submission.status }}</td>
                            <td class="px-4 py-2 text-slate-500">
                                {{ submission.submission_uuid ?? "—" }}
                            </td>
                            <td class="px-4 py-2">{{ submission.attempts }}</td>
                            <td class="px-4 py-2 text-slate-500">
                                {{ submission.last_error ?? "—" }}
                            </td>
                            <td class="px-4 py-2">
                                <div class="flex items-center gap-2">
                                    <Link
                                        :href="`/businesses/${props.business.id}/einvoice-submissions/${submission.id}`"
                                        class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                                    >
                                        {{ $t("einvoice.payload") }}
                                    </Link>
                                    <button
                                        v-if="submission.status === 'submitted'"
                                        type="button"
                                        :disabled="pollForm.processing"
                                        class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50 disabled:opacity-50"
                                        @click="poll(submission.id)"
                                    >
                                        {{ $t("einvoice.poll") }}
                                    </button>
                                    <button
                                        v-if="submission.status === 'submitted'"
                                        type="button"
                                        :disabled="cancelForm.processing"
                                        class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50 disabled:opacity-50"
                                        @click="cancel(submission.id)"
                                    >
                                        {{ $t("einvoice.cancel") }}
                                    </button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </AppLayout>
</template>
