<script setup lang="ts">
import { Link, useForm, usePage } from "@inertiajs/vue3";
import { computed } from "vue";
import { trans } from "laravel-vue-i18n";
import ListFilters from "../../../../Components/ListFilters.vue";
import Pagination from "../../../../Components/Pagination.vue";
import PrintButton from "../../../../Components/PrintButton.vue";
import AppLayout from "../../../../Layouts/AppLayout.vue";

interface Submission {
    id: number;
    document_type: string;
    document_id: number;
    document_url: string;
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
    submissions: {
        data: Submission[];
        links: { url: string | null; label: string; active: boolean }[];
        total: number;
    };
    filters: { search: string | null; status: string | null };
    statuses: string[];
    connection: Connection | null;
    counts: { submitted: number; cleared: number; rejected: number };
}>();

const retryForm = useForm({});
const page = usePage<{ permissions?: string[] }>();
const canManage = computed(
    () => page.props.permissions === undefined || page.props.permissions.includes("tax.manage"),
);

const pollForm = useForm({});
const cancelForm = useForm({});

function retry() {
    retryForm.post(`/businesses/${props.business.id}/einvoice-submissions/retry`);
}

function poll(id: number) {
    pollForm.post(`/businesses/${props.business.id}/einvoice-submissions/${id}/poll`);
}

function cancel(id: number) {
    if (!confirm(trans("einvoice.cancel_confirm"))) {
        return;
    }
    cancelForm.post(`/businesses/${props.business.id}/einvoice-submissions/${id}/cancel`);
}

function statusBadgeClass(status: string): string {
    if (status === "cleared") {
        return "bg-emerald-100 text-emerald-800";
    }
    if (status === "rejected" || status === "cancelled") {
        return "bg-red-100 text-red-800";
    }
    if (status === "submitted") {
        return "bg-amber-100 text-amber-800";
    }
    return "bg-slate-200 text-slate-700";
}
</script>

<template>
    <AppLayout>
        <div class="mx-auto flex max-w-6xl flex-col gap-6">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-bold">{{ $t("einvoice.title") }}</h1>
                    <p class="mt-1 text-sm text-slate-500">{{ $t("einvoice.subtitle") }}</p>
                </div>
                <PrintButton />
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
                <span class="text-sm text-slate-500">
                    {{ $t("einvoice.count_submitted") }}: {{ props.counts.submitted }} ·
                    {{ $t("einvoice.count_cleared") }}: {{ props.counts.cleared }} ·
                    {{ $t("einvoice.count_rejected") }}: {{ props.counts.rejected }}
                </span>
                <Link
                    :href="`/businesses/${props.business.id}/einvoice-connection`"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                >
                    {{ $t("einvoice.connection") }}
                </Link>
                <button
                    v-if="canManage"
                    type="button"
                    :disabled="retryForm.processing"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 disabled:opacity-50"
                    @click="retry"
                >
                    {{ $t("einvoice.retry") }}
                </button>
            </div>

            <ListFilters
                :filters="props.filters"
                :statuses="props.statuses"
                status-prefix="einvoice.statuses"
                lang-prefix="einvoice"
                :show-dates="false"
                :clear-href="`/businesses/${props.business.id}/einvoice-submissions`"
                class="print:hidden"
            />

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
                            v-for="submission in props.submissions.data"
                            :key="submission.id"
                            class="border-b border-slate-100 last:border-0"
                        >
                            <td class="px-4 py-2 font-medium">
                                <a
                                    :href="submission.document_url"
                                    class="text-cyan-700 hover:underline"
                                >
                                    {{ $t(`einvoice.document_${submission.document_type}`) }} #{{
                                        submission.document_id
                                    }}
                                </a>
                            </td>
                            <td class="px-4 py-2">
                                {{ $t(`einvoice.channel_${submission.channel}`) }}
                            </td>
                            <td class="px-4 py-2">
                                <span
                                    class="rounded-full px-2.5 py-0.5 text-xs font-medium"
                                    :class="statusBadgeClass(submission.status)"
                                >
                                    {{ $t(`einvoice.status_${submission.status}`) }}
                                </span>
                            </td>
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
                                        {{ $t("einvoice.details") }}
                                    </Link>
                                    <button
                                        v-if="canManage && submission.status === 'submitted'"
                                        type="button"
                                        :disabled="pollForm.processing"
                                        class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50 disabled:opacity-50"
                                        @click="poll(submission.id)"
                                    >
                                        {{ $t("einvoice.poll") }}
                                    </button>
                                    <button
                                        v-if="canManage && submission.status === 'submitted'"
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
                        <tr v-if="props.submissions.data.length === 0">
                            <td class="px-4 py-2 text-slate-500" colspan="7">
                                {{ $t("einvoice.empty") }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <Pagination :links="props.submissions.links" />
        </div>
    </AppLayout>
</template>
